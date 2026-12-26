<?php

namespace Tests\Feature;

use App\Mail\NarracionPublicada;
use App\Mail\SubscriberMagicLink;
use App\Models\Narracion;
use App\Models\Serie;
use App\Models\Subscriber;
use App\Models\User;
use App\Support\QrSvg;
use App\Support\SerieOrden;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeriePertenenciaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function narracion(string $titulo, array $extra = []): Narracion
    {
        return Narracion::create($extra + [
            'titulo' => $titulo,
            'contenido' => '<p>Texto de '.$titulo.'</p>',
            'slug' => Str::slug($titulo),
            'fecha_publicacion' => now()->subDay(),
            'estado' => 'publicado',
            'user_id' => $this->admin->id,
            'permiso_lectura' => 'publico',
        ]);
    }

    private function datos(array $extra = []): array
    {
        return $extra + [
            'titulo' => 'Pieza',
            'contenido' => '<p>Texto</p>',
            'fecha_publicacion' => now()->subDay()->toDateString(),
            'estado' => 'publicado',
        ];
    }

    public function test_una_serie_sin_orden_reune_sus_narraciones_por_fecha(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $b = $this->narracion('Segundo retrato', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subDays(2)]);
        $a = $this->narracion('Primer retrato', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subDays(5)]);
        $this->narracion('Otro texto');

        $respuesta = $this->get('/series')->assertOk()->assertSee('Retratos');
        $capitulos = $respuesta->viewData('seriesCards')->first()['capitulos']->pluck('titulo')->all();
        $this->assertSame(['Primer retrato', 'Segundo retrato'], $capitulos);

        $listado = $this->get('/narraciones')->assertOk()->viewData('narraciones')->pluck('titulo')->all();
        $this->assertSame(['Otro texto'], $listado);

        $this->get('/serie/'.$b->slug)->assertOk()->assertSee('Primer retrato');
    }

    public function test_sin_orden_no_hay_capitulo_siguiente_ni_valoracion_obligatoria(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $a = $this->narracion('Primer retrato', ['serie_id' => $serie->id, 'pide_valoracion' => true, 'fecha_publicacion' => now()->subDays(5)]);
        $this->narracion('Segundo retrato', ['serie_id' => $serie->id]);

        $this->get('/narracion/'.$a->slug)->assertOk()
            ->assertDontSee('Siguiente capítulo')
            ->assertSee('Ver toda la serie');
    }

    public function test_el_limite_de_proximos_tambien_cuenta_por_fecha_en_series_sin_orden(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $this->narracion('Ya publicado', ['serie_id' => $serie->id]);
        foreach ([3, 4, 5, 6] as $dias) {
            $this->narracion("Futuro $dias", ['serie_id' => $serie->id, 'estado' => 'promocion', 'fecha_publicacion' => now()->addDays($dias)]);
        }
        config(['series.avance_visibles' => 2]);

        $titulos = $this->get('/narraciones?q=Futuro')->assertOk()->viewData('narraciones')->pluck('titulo')->all();

        $this->assertSame(['Futuro 3', 'Futuro 4'], collect($titulos)->sort()->values()->all());
    }

    public function test_crear_una_narracion_con_serie_nueva_sin_orden_y_anadir_otra_a_ella(): void
    {
        $this->actingAs($this->admin)->post(route('admin.narraciones.store'), $this->datos([
            'titulo' => 'Uno', 'serie_nueva' => 'Retratos',
        ]))->assertRedirect();

        $serie = Serie::firstWhere('titulo', 'Retratos');
        $this->assertFalse($serie->ordenada);
        $this->assertSame($serie->id, Narracion::firstWhere('titulo', 'Uno')->serie_id);

        $this->actingAs($this->admin)->post(route('admin.narraciones.store'), $this->datos([
            'titulo' => 'Dos', 'serie_id' => $serie->id,
        ]))->assertRedirect();

        $this->assertSame(2, $serie->narraciones()->count());
    }

    public function test_en_una_serie_con_orden_el_capitulo_anterior_debe_ser_de_la_misma_serie(): void
    {
        $serie = Serie::create(['titulo' => 'Saga', 'ordenada' => true]);
        $ajena = $this->narracion('Ajena');

        $this->actingAs($this->admin)->post(route('admin.narraciones.store'), $this->datos([
            'serie_id' => $serie->id, 'after_id' => $ajena->id,
        ]))->assertSessionHasErrors('after_id');

        $uno = $this->narracion('Cap uno', ['serie_id' => $serie->id]);
        $this->actingAs($this->admin)->post(route('admin.narraciones.store'), $this->datos([
            'titulo' => 'Cap dos', 'serie_id' => $serie->id, 'after_id' => $uno->id,
        ]))->assertSessionDoesntHaveErrors();

        $this->assertSame($uno->id, Narracion::firstWhere('titulo', 'Cap dos')->after_id);
    }

    public function test_en_una_serie_sin_orden_se_ignora_el_capitulo_anterior(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $uno = $this->narracion('Uno', ['serie_id' => $serie->id]);

        $this->actingAs($this->admin)->post(route('admin.narraciones.store'), $this->datos([
            'titulo' => 'Dos', 'serie_id' => $serie->id, 'after_id' => $uno->id,
        ]))->assertSessionDoesntHaveErrors();

        $this->assertNull(Narracion::firstWhere('titulo', 'Dos')->after_id);
    }

    public function test_un_capitulo_con_anterior_hereda_o_crea_la_serie(): void
    {
        $uno = $this->narracion('Saga. Capítulo 1');
        $dos = $this->narracion('Saga. Capítulo 2', ['after_id' => $uno->id]);

        $this->assertNotNull($dos->serie_id);
        $this->assertSame($uno->fresh()->serie_id, $dos->serie_id);
        $this->assertSame('Saga', Serie::find($dos->serie_id)->titulo);
        $this->assertTrue(Serie::find($dos->serie_id)->ordenada);
    }

    public function test_el_admin_edita_y_borra_una_serie_sin_borrar_narraciones(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $n = $this->narracion('Uno', ['serie_id' => $serie->id]);

        $this->actingAs($this->admin)->get(route('admin.series.index'))->assertOk()->assertSee('Retratos');

        $this->actingAs($this->admin)->put(route('admin.series.update', $serie), [
            'titulo' => 'Retratos del pueblo', 'sinopsis' => 'Gente de aquí', 'ordenada' => '1',
        ])->assertRedirect();
        $serie->refresh();
        $this->assertSame('Retratos del pueblo', $serie->titulo);
        $this->assertTrue($serie->ordenada);

        $this->actingAs($this->admin)->delete(route('admin.series.destroy', $serie))->assertRedirect();
        $this->assertNull($n->fresh()->serie_id);
        $this->assertNotNull($n->fresh());
    }

    public function test_los_visitantes_no_entran_en_la_administracion_de_series(): void
    {
        $this->get(route('admin.series.index'))->assertRedirect();
    }

    public function test_el_listado_de_admin_presenta_cada_serie_en_una_sola_fila(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $this->narracion('Retrato uno', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subDays(8)]);
        $this->narracion('Suelta', ['fecha_publicacion' => now()->subDays(5)]);
        $this->narracion('Retrato dos', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subDays(2)]);

        $respuesta = $this->actingAs($this->admin)->get(route('admin.narraciones.index'))->assertOk()->assertSee('Retratos');

        $this->assertSame(['Retrato uno', 'Suelta'], $respuesta->viewData('narraciones')->pluck('titulo')->all());
        $this->assertSame(1, substr_count($respuesta->getContent(), 'Serie · 2 capítulos'));
        $respuesta->assertSee(route('admin.series.show', $serie), false)->assertDontSee('Retrato dos');
    }

    public function test_la_pagina_de_una_serie_en_admin_lista_los_capitulos(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => true]);
        $this->narracion('Retrato uno', ['serie_id' => $serie->id]);
        $this->narracion('Retrato dos', ['serie_id' => $serie->id, 'estado' => 'promocion', 'fecha_publicacion' => now()->addWeek()]);

        $this->actingAs($this->admin)->get(route('admin.series.show', $serie))
            ->assertOk()->assertSee('Retrato uno')->assertSee('Retrato dos')->assertSee('Guardar orden');
        $this->actingAs($this->admin)->get(route('admin.series.index'))->assertOk()->assertSee('Retratos')->assertSee('2 capítulos');
    }

    public function test_arrastrar_reordena_solo_los_no_publicados_y_reparte_las_fechas(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => true]);
        $uno = $this->narracion('Cap uno', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subWeek()]);
        $f2 = now()->addWeek()->toDateString();
        $f3 = now()->addWeeks(2)->toDateString();
        $f4 = now()->addWeeks(3)->toDateString();
        $dos = $this->narracion('Cap dos', ['serie_id' => $serie->id, 'after_id' => $uno->id, 'estado' => 'promocion', 'fecha_publicacion' => $f2]);
        $tres = $this->narracion('Cap tres', ['serie_id' => $serie->id, 'after_id' => $dos->id, 'estado' => 'promocion', 'fecha_publicacion' => $f3]);
        $cuatro = $this->narracion('Cap cuatro', ['serie_id' => $serie->id, 'after_id' => $tres->id, 'estado' => 'borrador', 'fecha_publicacion' => $f4]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.series.reordenar', $serie), ['orden' => [$cuatro->id, $dos->id, $tres->id]])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertNull($uno->fresh()->after_id);
        $this->assertSame($uno->id, $cuatro->fresh()->after_id);
        $this->assertSame($cuatro->id, $dos->fresh()->after_id);
        $this->assertSame($dos->id, $tres->fresh()->after_id);
        $this->assertSame($f2, $cuatro->fresh()->fecha_publicacion->toDateString());
        $this->assertSame($f3, $dos->fresh()->fecha_publicacion->toDateString());
        $this->assertSame($f4, $tres->fresh()->fecha_publicacion->toDateString());
        $this->assertSame('publicado', $uno->fresh()->estado);
    }

    public function test_reordenar_rechaza_listas_que_no_coinciden_o_series_sin_orden(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => true]);
        $uno = $this->narracion('Cap uno', ['serie_id' => $serie->id]);
        $dos = $this->narracion('Cap dos', ['serie_id' => $serie->id, 'after_id' => $uno->id, 'estado' => 'promocion', 'fecha_publicacion' => now()->addWeek()]);

        $this->actingAs($this->admin)->postJson(route('admin.series.reordenar', $serie), ['orden' => [$uno->id, $dos->id]])->assertStatus(422);

        $sinOrden = Serie::create(['titulo' => 'Sueltas', 'ordenada' => false]);
        $this->actingAs($this->admin)->postJson(route('admin.series.reordenar', $sinOrden), ['orden' => [$dos->id]])->assertStatus(422);
    }

    public function test_un_editor_no_reordena_series_con_capitulos_ajenos(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => true]);
        $uno = $this->narracion('Cap uno', ['serie_id' => $serie->id, 'user_id' => $editor->id]);
        $dos = $this->narracion('Cap dos', ['serie_id' => $serie->id, 'after_id' => $uno->id, 'estado' => 'promocion', 'fecha_publicacion' => now()->addWeek()]);

        $this->actingAs($editor)->postJson(route('admin.series.reordenar', $serie), ['orden' => [$dos->id]])->assertForbidden();
        $this->actingAs($editor)->get(route('admin.series.show', $serie))->assertOk();
    }

    public function test_con_filtros_el_listado_de_admin_va_plano(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $this->narracion('Retrato uno', ['serie_id' => $serie->id]);

        $this->actingAs($this->admin)->get(route('admin.narraciones.index', ['estado' => 'publicado']))
            ->assertOk()->assertDontSee('Serie · 2 capítulos')->assertSee('Retrato uno');
    }

    private function serieParaLibro(): Narracion
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'sinopsis' => 'Gente del pueblo', 'ordenada' => false]);
        $uno = $this->narracion('Retrato uno', [
            'serie_id' => $serie->id,
            'fecha_publicacion' => now()->subDays(5),
            'contenido' => '<p>Hola &nbsp; mundo<br>fin</p><script>alert(1)</script><img src="https://ejemplo.test/x.png">',
        ]);
        $this->narracion('Retrato dos', ['serie_id' => $serie->id]);

        return $uno;
    }

    private function abrirEpub($respuesta): \ZipArchive
    {
        $archivo = tempnam(sys_get_temp_dir(), 'ept');
        file_put_contents($archivo, $respuesta->baseResponse->getFile()->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($archivo));

        return $zip;
    }

    public function test_el_admin_descarga_la_serie_como_epub_valido(): void
    {
        $uno = $this->serieParaLibro();

        $respuesta = $this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk();
        $this->assertSame('application/epub+zip', $respuesta->headers->get('Content-Type'));
        $this->assertStringContainsString('retratos.epub', $respuesta->headers->get('Content-Disposition'));

        $zip = $this->abrirEpub($respuesta);
        $this->assertSame('mimetype', $zip->getNameIndex(0));
        $this->assertSame('application/epub+zip', $zip->getFromName('mimetype'));
        $this->assertStringContainsString('Retrato uno', $zip->getFromName('OEBPS/text/cap1.xhtml'));
        $this->assertStringContainsString('Retrato dos', $zip->getFromName('OEBPS/text/cap2.xhtml'));
        $this->assertStringContainsString($this->admin->email, $zip->getFromName('OEBPS/text/portada.xhtml'));
        $this->assertStringContainsString('Gente del pueblo', $zip->getFromName('OEBPS/text/portada.xhtml'));
        $this->assertStringContainsString(parse_url(url('/'), PHP_URL_HOST), $zip->getFromName('OEBPS/text/portada.xhtml'));

        foreach (['OEBPS/content.opf', 'OEBPS/nav.xhtml', 'OEBPS/toc.ncx', 'OEBPS/text/portada.xhtml', 'OEBPS/text/cap1.xhtml', 'OEBPS/text/cap2.xhtml', 'META-INF/container.xml'] as $parte) {
            $doc = new \DOMDocument;
            $this->assertTrue($doc->loadXML($zip->getFromName($parte)), "XML mal formado: $parte");
        }

        $cap1 = $zip->getFromName('OEBPS/text/cap1.xhtml');
        $this->assertStringNotContainsString('<script', $cap1);
        $this->assertStringNotContainsString('ejemplo.test', $cap1);
        $this->assertStringContainsString('Hola', $cap1);
        $this->assertStringContainsString('<br/>', $cap1);
    }

    public function test_un_suscriptor_puede_descargar_y_un_visitante_va_a_suscribirse(): void
    {
        $uno = $this->serieParaLibro();

        $this->get(route('narraciones.serie.epub', $uno->slug))->assertRedirect(route('suscripcion.form', ['slug' => $uno->slug, 'libro' => 1]));

        $sub = Subscriber::create(['email' => 'lector@example.com', 'token' => 'tok123', 'verified_at' => now()]);
        $respuesta = $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.serie.epub', $uno->slug))->assertOk();
        $this->assertStringContainsString('lector@example.com', $this->abrirEpub($respuesta)->getFromName('OEBPS/text/portada.xhtml'));
    }

    public function test_una_narracion_suelta_no_tiene_epub_y_los_borradores_no_salen(): void
    {
        $suelta = $this->narracion('Suelta');
        $this->actingAs($this->admin)->get(route('narraciones.serie.epub', $suelta->slug))->assertNotFound();

        $uno = $this->serieParaLibro();
        $this->narracion('Borrador del libro', ['serie_id' => $uno->serie_id, 'estado' => 'borrador']);
        $zip = $this->abrirEpub($this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk());
        $this->assertFalse($zip->getFromName('OEBPS/text/cap3.xhtml'));
    }

    public function test_serie_completa_lleva_los_de_promocion_con_texto_entero_y_sin_proximo(): void
    {
        $uno = $this->serieParaLibro();
        $this->narracion('Retrato tres', [
            'serie_id' => $uno->serie_id,
            'estado' => 'promocion',
            'fecha_publicacion' => now()->addDays(10),
            'contenido' => '<p>Texto entero del tres</p>',
        ]);

        $zip = $this->abrirEpub($this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk());

        $this->assertStringContainsString('Texto entero del tres', $zip->getFromName('OEBPS/text/cap3.xhtml'));
        $this->assertStringNotContainsString('Próximo capítulo', (string) $zip->getFromName('OEBPS/text/fin.xhtml'));
    }

    public function test_serie_con_borrador_no_es_completa_y_el_libro_sigue_sin_promocion(): void
    {
        $uno = $this->serieParaLibro();
        $this->narracion('Retrato tres', ['serie_id' => $uno->serie_id, 'estado' => 'promocion', 'fecha_publicacion' => now()->addDays(10)]);
        $this->narracion('Retrato cuatro', ['serie_id' => $uno->serie_id, 'estado' => 'borrador']);

        $this->assertNull(SerieOrden::capitulosSiCompleta($uno->serie_id));
        $zip = $this->abrirEpub($this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk());
        $this->assertFalse($zip->getFromName('OEBPS/text/cap3.xhtml'));

        $this->get(route('narraciones.serie.qr', $uno->slug))->assertNotFound();
        $this->get(route('narraciones.serie', $uno->slug))->assertOk()->assertDontSee('La serie completa, en un libro');
    }

    public function test_una_serie_completa_muestra_el_qr_y_su_pagina_grande(): void
    {
        $uno = $this->serieParaLibro();
        $this->narracion('Retrato tres', ['serie_id' => $uno->serie_id, 'estado' => 'promocion', 'fecha_publicacion' => now()->addDays(10)]);
        $this->narracion('Retrato privado', ['serie_id' => $uno->serie_id, 'estado' => 'borrador', 'permiso_lectura' => 'privado']);

        $this->assertCount(3, SerieOrden::capitulosSiCompleta($uno->serie_id));

        $serie = $this->get(route('narraciones.serie', $uno->slug))->assertOk()->assertSee('La serie completa, en un libro')->assertSee('<svg', false);
        $serie->assertSee(route('narraciones.serie.qr', $uno->slug), false);

        $qr = $this->get(route('narraciones.serie.qr', $uno->slug))->assertOk()->assertSee('<svg', false)->assertSee('Los 3 capítulos');
        $qr->assertSee(route('narraciones.serie.epub', $uno->slug), false);
    }

    public function test_la_tarjeta_de_la_serie_completa_enseña_el_qr_a_un_visitante_y_la_incompleta_no(): void
    {
        $uno = $this->serieParaLibro();
        $this->get('/series')->assertOk()->assertSee('solo para suscriptores');

        $this->narracion('Retrato borrador', ['serie_id' => $uno->serie_id, 'estado' => 'borrador']);
        $this->get('/series')->assertOk()->assertDontSee('solo para suscriptores');
    }

    public function test_la_ayuda_del_libro_se_ve_y_se_enlaza_desde_la_serie_completa(): void
    {
        $this->get(route('ayuda.libro'))->assertOk()->assertSee('Kindle')->assertSee('iPhone')->assertSee('Android');

        $uno = $this->serieParaLibro();
        $this->get(route('narraciones.serie', $uno->slug))->assertOk()->assertSee(route('ayuda.libro'), false);
        $this->get('/series')->assertOk()->assertSee(route('ayuda.libro'), false);
    }

    public function test_las_descargas_del_libro_se_cuentan_con_su_origen_y_sin_visitantes_ni_admin(): void
    {
        $uno = $this->serieParaLibro();
        $sub = Subscriber::create(['email' => 'lector@example.com', 'token' => 'tok123', 'verified_at' => now()]);

        $this->get(route('narraciones.serie.epub', $uno->slug))->assertRedirect();
        $this->assertSame(0, DB::table('serie_descargas')->count());

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.serie.epub', $uno->slug))->assertOk();
        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.serie.epub', [$uno->slug, 'qr' => 1]))->assertOk();

        $filas = DB::table('serie_descargas')->orderBy('id')->get();
        $this->assertCount(2, $filas);
        $this->assertSame(['web', 'qr'], $filas->pluck('origen')->all());
        $this->assertSame([$sub->id, $sub->id], $filas->pluck('subscriber_id')->all());
        $this->assertTrue((bool) $filas[0]->completa);

        $this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk();
        $this->assertSame(2, DB::table('serie_descargas')->count());

        $this->actingAs($this->admin)->get(route('admin.series.index'))->assertOk()
            ->assertSee('2 descargas')->assertSee('1 persona distinta')->assertSee('1 desde el QR');
    }

    public function test_el_qr_de_la_serie_lleva_el_origen_qr(): void
    {
        $uno = $this->serieParaLibro();
        $enlace = route('narraciones.serie.epub', [$uno->slug, 'qr' => 1]);

        $svg = $this->get(route('narraciones.serie.qr', $uno->slug))->viewData('qrSvg');
        $this->assertSame(QrSvg::svg($enlace, 360), $svg);
    }

    public function test_la_ficha_admin_de_la_serie_muestra_los_contadores_de_cada_capitulo(): void
    {
        $uno = $this->serieParaLibro();
        $uno->forceFill(['count_read' => 7])->save();
        DB::table('narracion_reactions')->insert([
            ['narracion_id' => $uno->id, 'identifier' => 'a', 'tipo' => 'like'],
            ['narracion_id' => $uno->id, 'identifier' => 'b', 'tipo' => 'like'],
            ['narracion_id' => $uno->id, 'identifier' => 'c', 'tipo' => 'dislike'],
        ]);

        $respuesta = $this->actingAs($this->admin)->get(route('admin.series.show', $uno->serie_id))->assertOk();

        $this->assertSame(['lecturas' => 7, 'likes' => 2, 'dislikes' => 1, 'comentarios' => 0], $respuesta->viewData('contadores')[$uno->id]);
        $respuesta->assertSee('7 lecturas en total');
    }

    public function test_quien_pide_el_libro_sin_ser_suscriptor_recibe_un_enlace_que_lleva_a_la_descarga(): void
    {
        Mail::fake();
        $uno = $this->serieParaLibro();

        $this->get(route('narraciones.serie.epub', [$uno->slug, 'qr' => 1]))
            ->assertRedirect(route('suscripcion.form', ['slug' => $uno->slug, 'libro' => 1, 'qr' => 1]));

        $this->get(route('suscripcion.form', ['slug' => $uno->slug, 'libro' => 1, 'qr' => 1]))->assertOk()
            ->assertSee('name="libro"', false)->assertSee('name="qr"', false);

        $this->post(route('suscripcion.store'), ['email' => 'nuevo@example.com', 'slug' => $uno->slug, 'libro' => 1, 'qr' => 1])->assertOk();

        $token = Subscriber::where('email', 'nuevo@example.com')->value('token');
        Mail::assertSent(SubscriberMagicLink::class, function ($mail) use ($token, $uno) {
            return $mail->libro && $mail->accessUrl === route('suscripcion.acceder', ['token' => $token, 'redirect' => $uno->slug, 'libro' => 1, 'qr' => 1]);
        });

        $this->get(route('suscripcion.acceder', ['token' => $token, 'redirect' => $uno->slug, 'libro' => 1, 'qr' => 1]))
            ->assertRedirect(route('narraciones.serie.epub', [$uno->slug, 'qr' => 1]))
            ->assertCookie('subscriber_token');
    }

    public function test_el_enlace_normal_de_suscripcion_sigue_llevando_al_capitulo(): void
    {
        Mail::fake();
        $uno = $this->serieParaLibro();

        $this->post(route('suscripcion.store'), ['email' => 'otro@example.com', 'slug' => $uno->slug])->assertOk();
        $token = Subscriber::where('email', 'otro@example.com')->value('token');
        Mail::assertSent(SubscriberMagicLink::class, fn ($mail) => ! $mail->libro && ! str_contains($mail->accessUrl, 'libro='));

        $this->get(route('suscripcion.acceder', ['token' => $token, 'redirect' => $uno->slug]))->assertRedirect(route('narraciones.show', $uno->slug));
    }

    public function test_en_el_movil_el_qr_se_oculta_y_hay_un_boton_de_descarga(): void
    {
        $uno = $this->serieParaLibro();

        $this->get('/series')->assertOk()->assertSee('libro-solo-movil', false)->assertSee('qr-solo-pc', false)->assertSee('max-width: 768px', false);
        $this->get(route('narraciones.serie', $uno->slug))->assertOk()->assertSee('qr-solo-pc', false);
    }

    public function test_el_libro_no_muestra_la_fecha_ni_repite_el_titulo_del_capitulo(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $uno = $this->narracion('Retrato uno', [
            'serie_id' => $serie->id,
            'fecha_publicacion' => now()->subDays(5),
            'contenido' => '<span id="docs-x"><h1 dir="ltr" style="margin:0">RETRATO —uno</h1><p>Cuerpo del uno</p></span>',
        ]);
        $this->narracion('Retrato dos', ['serie_id' => $serie->id, 'contenido' => '<h2>Otro título</h2><p>Cuerpo del dos</p>']);

        $zip = $this->abrirEpub($this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk());
        $cap1 = $zip->getFromName('OEBPS/text/cap1.xhtml');
        $cap2 = $zip->getFromName('OEBPS/text/cap2.xhtml');

        $this->assertStringNotContainsString(now()->subDays(5)->translatedFormat('Y'), strip_tags($cap1));
        $this->assertStringNotContainsString('class="fecha"', $cap1);
        $this->assertSame(1, substr_count($cap1, '<h1'));
        $this->assertStringNotContainsString('RETRATO —uno', $cap1);
        $this->assertStringContainsString('Cuerpo del uno', $cap1);
        $this->assertStringContainsString('Otro título', $cap2);
    }

    public function test_las_imagenes_subidas_desde_el_editor_van_dentro_del_libro(): void
    {
        $dir = storage_path('app/public/narraciones/images');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $archivo = $dir.'/prueba-epub.png';
        file_put_contents($archivo, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        try {
            $serie = Serie::create(['titulo' => 'Fotos', 'ordenada' => false]);
            $uno = $this->narracion('Con foto', ['serie_id' => $serie->id, 'contenido' => '<p>Mira</p><img src="http://hartacho.test/storage/narraciones/images/prueba-epub.png">']);
            $this->narracion('Sin foto', ['serie_id' => $serie->id]);

            $zip = $this->abrirEpub($this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk());

            $this->assertStringContainsString('../images/img1.png', $zip->getFromName('OEBPS/text/cap1.xhtml'));
            $this->assertNotFalse($zip->getFromName('OEBPS/images/img1.png'));
            $this->assertStringContainsString('images/img1.png', $zip->getFromName('OEBPS/content.opf'));
        } finally {
            @unlink($archivo);
        }
    }

    public function test_el_correo_de_un_capitulo_nuevo_ofrece_el_libro_de_la_serie(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $this->narracion('Retrato uno', ['serie_id' => $serie->id]);
        $nuevo = $this->narracion('Retrato dos', ['serie_id' => $serie->id]);

        $html = (new NarracionPublicada($nuevo))->render();

        $this->assertStringContainsString('serie «Retratos»', $html);
        $this->assertStringContainsString(route('narraciones.serie.epub', $nuevo->slug), $html);
    }

    public function test_el_correo_de_una_narracion_suelta_no_menciona_el_libro(): void
    {
        $suelta = $this->narracion('Suelta');

        $this->assertStringNotContainsString('EPUB', (new NarracionPublicada($suelta))->render());
    }

    public function test_la_ultima_pagina_de_una_serie_incompleta_anuncia_el_siguiente_capitulo_pendiente(): void
    {
        $serie = Serie::create(['titulo' => 'Linaje', 'ordenada' => false]);
        $uno = $this->narracion('Linaje. Capítulo 1 — El origen', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subDays(9)]);
        $this->narracion('Linaje. Capítulo 2 — El viaje', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subDays(2)]);
        $this->narracion('Linaje. Capítulo 3 — La partida', ['serie_id' => $serie->id, 'estado' => 'promocion', 'fecha_publicacion' => now()->addDays(3)]);
        $this->narracion('Linaje. Capítulo 4 — El regreso', ['serie_id' => $serie->id, 'estado' => 'promocion', 'fecha_publicacion' => now()->addDays(10)]);
        $this->narracion('Linaje. Capítulo 5 — El final', ['serie_id' => $serie->id, 'estado' => 'borrador', 'fecha_publicacion' => now()->addDays(17)]);

        $zip = $this->abrirEpub($this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk());
        $fin = $zip->getFromName('OEBPS/text/fin.xhtml');

        $this->assertStringContainsString('Siguiente capítulo', $fin);
        $this->assertStringContainsString('LINAJE — La partida', $fin);
        $this->assertStringContainsString(route('suscripcion.form'), $fin);
        $this->assertStringNotContainsString('El regreso', $fin);
        $this->assertStringContainsString(now()->addDays(3)->translatedFormat('j \d\e F'), $fin);
        $this->assertStringContainsString('fin.xhtml', $zip->getFromName('OEBPS/content.opf'));
    }

    public function test_la_ultima_pagina_siempre_lleva_los_enlaces_a_la_serie_y_a_la_suscripcion(): void
    {
        $uno = $this->serieParaLibro();

        $zip = $this->abrirEpub($this->actingAs($this->admin)->get(route('narraciones.serie.epub', $uno->slug))->assertOk());
        $fin = $zip->getFromName('OEBPS/text/fin.xhtml');

        $this->assertStringNotContainsString('Siguiente capítulo', $fin);
        $this->assertStringContainsString(route('narraciones.serie', $uno->slug), $fin);
        $this->assertStringContainsString(route('suscripcion.form'), $fin);
        $this->assertStringContainsString('fin.xhtml', $zip->getFromName('OEBPS/content.opf'));

        $doc = new \DOMDocument;
        $this->assertTrue($doc->loadXML($fin));
    }
}
