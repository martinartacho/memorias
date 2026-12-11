<?php

namespace Tests\Feature;

use App\Models\Narracion;
use App\Models\Serie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_el_listado_de_admin_presenta_cada_serie_con_sus_capitulos(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $this->narracion('Retrato uno', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subDays(8)]);
        $this->narracion('Suelta', ['fecha_publicacion' => now()->subDays(5)]);
        $this->narracion('Retrato dos', ['serie_id' => $serie->id, 'fecha_publicacion' => now()->subDays(2)]);

        $respuesta = $this->actingAs($this->admin)->get(route('admin.narraciones.index'))->assertOk()->assertSee('Serie · Retratos');

        $this->assertSame(['Retrato uno', 'Retrato dos', 'Suelta'], $respuesta->viewData('narraciones')->pluck('titulo')->all());
        $this->assertSame(1, substr_count($respuesta->getContent(), 'Serie · Retratos'));
    }

    public function test_con_filtros_el_listado_de_admin_va_plano(): void
    {
        $serie = Serie::create(['titulo' => 'Retratos', 'ordenada' => false]);
        $this->narracion('Retrato uno', ['serie_id' => $serie->id]);

        $this->actingAs($this->admin)->get(route('admin.narraciones.index', ['estado' => 'publicado']))
            ->assertOk()->assertDontSee('Serie · Retratos');
    }
}
