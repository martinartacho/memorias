<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Narracion;
use App\Models\NotaBeta;
use App\Models\Serie;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotasBetaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Narracion $cap;

    private Subscriber $lector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $serie = Serie::create(['titulo' => 'Novela', 'ordenada' => true]);
        $this->cap = Narracion::create([
            'titulo' => 'Cap 1', 'contenido' => '<p>'.str_repeat('a ', 300).'TEXTO-CAP</p>', 'slug' => 'cap-1',
            'fecha_publicacion' => now()->addDays(3), 'estado' => 'beta', 'user_id' => $this->admin->id,
            'permiso_lectura' => 'publico', 'serie_id' => $serie->id,
        ]);
        $this->lector = Subscriber::create(['email' => 'beta@example.com', 'token' => 'tok-beta', 'verified_at' => now()]);
        $serie->lectoresBeta()->attach($this->lector->id);
    }

    private function comoLector(?Subscriber $s = null)
    {
        return $this->withCookie('subscriber_token', ($s ?? $this->lector)->token);
    }

    public function test_el_lector_beta_ve_el_formulario_y_envia_una_nota(): void
    {
        $this->comoLector()->get('/narracion/cap-1')->assertOk()->assertSee('Tus notas para el autor');

        $this->comoLector()->post('/narracion/cap-1/nota-beta', ['contenido' => 'Me pierdo en el segundo párrafo'])
            ->assertRedirect();

        $this->assertDatabaseHas('notas_beta', ['narracion_id' => $this->cap->id, 'subscriber_id' => $this->lector->id, 'resuelta' => false]);
        $this->comoLector()->get('/narracion/cap-1')->assertSee('Me pierdo en el segundo párrafo');
    }

    public function test_quien_no_es_lector_beta_no_puede_escribir_notas(): void
    {
        $otro = Subscriber::create(['email' => 'otro@example.com', 'token' => 'tok-otro', 'verified_at' => now()]);

        $this->comoLector($otro)->post('/narracion/cap-1/nota-beta', ['contenido' => 'x'])->assertForbidden();
        $this->post('/narracion/cap-1/nota-beta', ['contenido' => 'x'])->assertForbidden();
        $this->assertDatabaseCount('notas_beta', 0);
    }

    public function test_un_lector_no_ve_las_notas_de_otro(): void
    {
        $otro = Subscriber::create(['email' => 'otro@example.com', 'token' => 'tok-otro', 'verified_at' => now()]);
        $this->cap->serie->lectoresBeta()->attach($otro->id);
        NotaBeta::create(['narracion_id' => $this->cap->id, 'subscriber_id' => $otro->id, 'contenido' => 'NOTA-AJENA']);

        $this->comoLector()->get('/narracion/cap-1')->assertOk()->assertDontSee('NOTA-AJENA');
    }

    public function test_el_lector_edita_y_borra_solo_sus_notas_pendientes(): void
    {
        $nota = NotaBeta::create(['narracion_id' => $this->cap->id, 'subscriber_id' => $this->lector->id, 'contenido' => 'antes']);

        $this->comoLector()->put(route('nota-beta.update', $nota), ['contenido' => 'despues'])->assertRedirect();
        $this->assertSame('despues', $nota->fresh()->contenido);

        $nota->update(['resuelta' => true]);
        $this->comoLector()->put(route('nota-beta.update', $nota), ['contenido' => 'otra'])->assertForbidden();
        $this->comoLector()->delete(route('nota-beta.destroy', $nota))->assertForbidden();

        $nota->update(['resuelta' => false]);
        $this->comoLector()->delete(route('nota-beta.destroy', $nota))->assertRedirect();
        $this->assertDatabaseCount('notas_beta', 0);
    }

    public function test_el_admin_ve_las_notas_y_las_marca_como_resueltas(): void
    {
        $nota = NotaBeta::create(['narracion_id' => $this->cap->id, 'subscriber_id' => $this->lector->id, 'contenido' => 'NOTA-LECTOR']);

        $this->actingAs($this->admin)->get('/narracion/cap-1')->assertOk()->assertSee('NOTA-LECTOR')->assertSee('beta@example.com');
        $this->actingAs($this->admin)->get(route('admin.series.show', $this->cap->serie))->assertOk()->assertSee('NOTA-LECTOR');

        $this->actingAs($this->admin)->patch(route('admin.notas-beta.resolver', $nota))->assertRedirect();
        $this->assertTrue($nota->fresh()->resuelta);
    }

    public function test_un_editor_ajeno_no_puede_resolver_ni_ver_el_correo(): void
    {
        $nota = NotaBeta::create(['narracion_id' => $this->cap->id, 'subscriber_id' => $this->lector->id, 'contenido' => 'NOTA-LECTOR']);
        $editor = User::factory()->create(['role' => 'editor']);

        $this->actingAs($editor)->patch(route('admin.notas-beta.resolver', $nota))->assertForbidden();

        $this->cap->update(['user_id' => $editor->id]);
        $this->actingAs($editor)->get('/narracion/cap-1')->assertOk()->assertSee('NOTA-LECTOR')->assertDontSee('beta@example.com');
        $this->actingAs($editor)->patch(route('admin.notas-beta.resolver', $nota))->assertRedirect();
    }

    public function test_un_visitante_nunca_ve_las_notas(): void
    {
        NotaBeta::create(['narracion_id' => $this->cap->id, 'subscriber_id' => $this->lector->id, 'contenido' => 'NOTA-LECTOR']);
        $this->cap->update(['estado' => 'publicado', 'fecha_publicacion' => now()->subDay()]);

        $this->get('/narracion/cap-1')->assertOk()->assertDontSee('NOTA-LECTOR');
        $this->comoLector()->post('/narracion/cap-1/nota-beta', ['contenido' => 'tarde'])->assertForbidden();
    }
}
