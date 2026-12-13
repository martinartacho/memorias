<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Narracion;
use App\Models\Serie;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VentanaPromocionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        config(['series.promocion_dias' => 45, 'series.avance_visibles' => 99]);
    }

    private function promo(string $slug, int $dias, array $extra = []): Narracion
    {
        return Narracion::create($extra + [
            'titulo' => 'Titulo '.$slug,
            'contenido' => '<p>'.str_repeat('a ', 400).'TEXTO-'.$slug.'</p>',
            'slug' => $slug,
            'fecha_publicacion' => now()->addDays($dias),
            'estado' => 'promocion',
            'user_id' => $this->admin->id,
            'permiso_lectura' => 'publico',
        ]);
    }

    public function test_el_listado_publico_solo_presenta_promociones_dentro_de_la_ventana(): void
    {
        $this->promo('cercana', 44);
        $this->promo('limite', 45);
        $this->promo('lejana', 46);

        $titulos = $this->get('/narraciones')->assertOk()->viewData('narraciones')->pluck('slug')->all();

        $this->assertContains('cercana', $titulos);
        $this->assertContains('limite', $titulos);
        $this->assertNotContains('lejana', $titulos);
    }

    public function test_una_promocion_lejana_no_se_abre_para_visitantes(): void
    {
        $this->promo('lejana', 60);
        $this->promo('cercana', 10);

        $this->get(route('narraciones.show', 'lejana'))->assertNotFound();
        $this->get(route('narraciones.show', 'cercana'))->assertOk();
    }

    public function test_el_admin_y_el_lector_beta_ven_las_promociones_lejanas(): void
    {
        $lejana = $this->promo('lejana', 90);
        $sub = Subscriber::create(['email' => 'beta@example.com', 'token' => 'tok-beta', 'verified_at' => now()]);
        $lejana->lectoresBeta()->attach($sub->id);

        $this->actingAs($this->admin)->get(route('narraciones.show', 'lejana'))->assertOk()->assertSee('TEXTO-lejana', false);
        $this->actingAs($this->admin)->get('/narraciones')->assertOk()->assertSee('Titulo lejana');
        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', 'lejana'))->assertOk()->assertSee('TEXTO-lejana', false);
    }

    public function test_los_capitulos_de_serie_fuera_de_la_ventana_no_se_anuncian(): void
    {
        $serie = Serie::create(['titulo' => 'Linaje', 'ordenada' => true]);
        $uno = $this->promo('uno', -10, ['estado' => 'publicado', 'serie_id' => $serie->id]);
        $dos = $this->promo('dos', 30, ['serie_id' => $serie->id, 'after_id' => $uno->id]);
        $tres = $this->promo('tres', 80, ['serie_id' => $serie->id, 'after_id' => $dos->id]);
        $this->promo('cuatro-publicado', -5, ['estado' => 'publicado', 'serie_id' => $serie->id, 'after_id' => $uno->id, 'titulo' => 'Cuatro']);

        $html = $this->get('/series')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'Próximamente ·'));
        $this->get(route('narraciones.show', $tres->slug))->assertNotFound();
        $this->get(route('narraciones.show', $dos->slug))->assertOk();
    }

    public function test_el_limite_se_puede_cambiar_por_configuracion(): void
    {
        $this->promo('lejana', 60);
        config(['series.promocion_dias' => 90]);

        $this->get(route('narraciones.show', 'lejana'))->assertOk();
    }
}
