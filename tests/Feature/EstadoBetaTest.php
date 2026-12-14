<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Narracion;
use App\Models\Serie;
use App\Models\Subscriber;
use App\Models\User;
use App\Support\EnlaceBeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstadoBetaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Serie $serie;

    /** @var array<int, Narracion> */
    private array $caps = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->serie = Serie::create(['titulo' => 'Aprender a no mirar', 'ordenada' => true]);
        $previo = null;
        foreach ([1, 2, 3] as $n) {
            $previo = $this->caps[$n] = Narracion::create([
                'titulo' => "Capitulo $n",
                'contenido' => '<p>'.str_repeat('a ', 400)."TEXTO-BETA-$n</p>",
                'slug' => "beta-cap-$n",
                'fecha_publicacion' => now()->addDays($n),
                'estado' => 'beta',
                'user_id' => $this->admin->id,
                'permiso_lectura' => 'publico',
                'serie_id' => $this->serie->id,
                'after_id' => $previo?->id,
            ]);
        }
    }

    private function lector(string $email = 'beta@example.com'): Subscriber
    {
        return Subscriber::create(['email' => $email, 'token' => 'tok-'.$email, 'verified_at' => now()]);
    }

    public function test_los_visitantes_no_ven_ni_listan_nada_en_beta(): void
    {
        foreach ($this->caps as $cap) {
            $this->get('/narracion/'.$cap->slug)->assertNotFound();
        }

        $this->get('/narraciones')->assertOk()->assertDontSee('Capitulo 1')->assertDontSee('Aprender a no mirar');
        $this->get('/series')->assertOk()->assertDontSee('Aprender a no mirar');
        $this->get('/serie/beta-cap-1')->assertNotFound();
    }

    public function test_un_suscriptor_que_no_es_lector_beta_tampoco(): void
    {
        $otro = $this->lector('otro@example.com');
        $this->serie->lectoresBeta()->attach($this->lector()->id);

        $this->withCookie('subscriber_token', $otro->token)
            ->get('/narracion/beta-cap-1')->assertNotFound();
    }

    public function test_el_lector_beta_de_la_serie_lee_los_capitulos_beta(): void
    {
        $lector = $this->lector();
        $this->serie->lectoresBeta()->attach($lector->id);

        $this->withCookie('subscriber_token', $lector->token)
            ->get('/narracion/beta-cap-2')
            ->assertOk()
            ->assertSee('TEXTO-BETA-2')
            ->assertSee('Lectura anticipada')
            ->assertSee('Beta (lectura cero)')
            ->assertSee('Capitulo 3');

        $this->assertSame(0, (int) $this->caps[2]->fresh()->count_read);
    }

    public function test_el_lector_beta_de_un_solo_capitulo_solo_lee_ese(): void
    {
        $lector = $this->lector();
        $this->caps[2]->lectoresBeta()->attach($lector->id);

        $this->withCookie('subscriber_token', $lector->token)
            ->get('/narracion/beta-cap-2')->assertOk()->assertSee('TEXTO-BETA-2');
        $this->withCookie('subscriber_token', $lector->token)
            ->get('/narracion/beta-cap-1')->assertNotFound();
    }

    public function test_el_admin_lee_el_estado_beta(): void
    {
        $this->actingAs($this->admin)->get('/narracion/beta-cap-1')->assertOk()->assertSee('TEXTO-BETA-1');
    }

    public function test_el_enlace_de_serie_sin_publicados_aterriza_en_el_primer_capitulo(): void
    {
        $lector = $this->lector();
        $this->serie->lectoresBeta()->attach($lector->id);

        $enlace = EnlaceBeta::serie($this->serie, $lector);

        $this->assertStringContainsString('redirect=beta-cap-1', $enlace);
        $this->assertStringNotContainsString('serie=', $enlace);
        $this->get($enlace)->assertRedirect('/narracion/beta-cap-1');
    }

    public function test_el_admin_puede_pasar_una_narracion_a_beta_y_anadir_lector_a_un_capitulo_beta(): void
    {
        $lector = $this->lector();

        $this->actingAs($this->admin)
            ->post(route('admin.series.beta.add', $this->serie), ['subscriber_id' => $lector->id, 'narracion_id' => $this->caps[2]->id])
            ->assertRedirect();
        $this->assertTrue($this->caps[2]->lectoresBeta()->whereKey($lector->id)->exists());

        $this->actingAs($this->admin)
            ->put(route('admin.narraciones.update', $this->caps[1]), [
                'titulo' => 'Capitulo 1',
                'contenido' => '<p>x</p>',
                'fecha_publicacion' => now()->addDay()->toDateString(),
                'estado' => 'beta',
            ])->assertSessionDoesntHaveErrors();
        $this->assertSame('beta', $this->caps[1]->fresh()->estado);
    }

    public function test_el_comando_de_publicacion_no_toca_las_narraciones_beta(): void
    {
        $this->caps[1]->update(['fecha_publicacion' => now()->subDay()]);

        $this->artisan('narraciones:publicar-programadas')->assertSuccessful();

        $this->assertSame('beta', $this->caps[1]->fresh()->estado);
    }
}
