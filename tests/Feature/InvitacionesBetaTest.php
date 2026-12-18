<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\LectorBetaInvitacion;
use App\Mail\NarracionPublicada;
use App\Models\Narracion;
use App\Models\NotaBeta;
use App\Models\Serie;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvitacionesBetaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Serie $serie;

    private Narracion $cap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Pepe Martín']);
        $this->serie = Serie::create(['titulo' => 'Aprender a no mirar', 'ordenada' => true]);
        $this->cap = Narracion::create([
            'titulo' => 'Cap 1', 'contenido' => '<p>'.str_repeat('a ', 300).'TEXTO-CAP</p>', 'slug' => 'cap-1',
            'fecha_publicacion' => now()->addDays(3), 'estado' => 'beta', 'user_id' => $this->admin->id,
            'permiso_lectura' => 'publico', 'serie_id' => $this->serie->id,
        ]);
    }

    public function test_invitar_a_alguien_que_no_es_suscriptor_lo_crea_como_solo_beta_y_envia_el_correo(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)->post(route('admin.series.beta.invite', $this->serie), [
            'email' => '  Marta@Example.com ', 'nombre' => 'Marta',
        ])->assertRedirect();

        $s = Subscriber::where('email', 'marta@example.com')->firstOrFail();
        $this->assertTrue($s->solo_beta);
        $this->assertNotNull($s->verified_at);
        $this->assertSame('Marta', $s->nombre);

        $caduca = $this->serie->lectoresBeta()->whereKey($s->id)->first()->pivot->caduca_el;
        $this->assertTrue(Carbon::parse($caduca)->between(now()->addDays(29), now()->addDays(31)));

        Mail::assertSent(LectorBetaInvitacion::class, function (LectorBetaInvitacion $m) {
            $html = $m->render();

            return $m->hasTo('marta@example.com')
                && str_contains($html, 'Hola Marta,')
                && str_contains($html, 'Soy Pepe Martín')
                && str_contains($html, 'colaborar como lector beta de «Aprender a no mirar»')
                && str_contains($html, 'La invitación caduca el')
                && str_contains($html, 'Gracias por tu tiempo');
        });
    }

    public function test_invitar_a_un_suscriptor_existente_no_lo_convierte_en_solo_beta(): void
    {
        Mail::fake();
        $s = Subscriber::create(['email' => 'ya@example.com', 'token' => 't1', 'verified_at' => now()]);

        $this->actingAs($this->admin)->post(route('admin.series.beta.invite', $this->serie), ['email' => 'ya@example.com'])->assertRedirect();

        $this->assertFalse($s->fresh()->solo_beta);
        $this->assertSame(1, Subscriber::count());
    }

    public function test_invitar_a_un_solo_capitulo(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)->post(route('admin.series.beta.invite', $this->serie), [
            'email' => 'solo@example.com', 'narracion_id' => $this->cap->id,
        ])->assertRedirect();

        $s = Subscriber::where('email', 'solo@example.com')->firstOrFail();
        $this->assertTrue($this->cap->lectoresBeta()->whereKey($s->id)->exists());
        $this->assertFalse($this->serie->lectoresBeta()->whereKey($s->id)->exists());
    }

    public function test_sin_nombre_el_saludo_es_solo_hola(): void
    {
        Mail::fake();
        $this->actingAs($this->admin)->post(route('admin.series.beta.invite', $this->serie), ['email' => 'x@example.com']);

        Mail::assertSent(LectorBetaInvitacion::class, fn (LectorBetaInvitacion $m) => str_contains($m->render(), 'Hola,'));
    }

    public function test_una_invitacion_caducada_no_da_acceso_y_reenviarla_la_renueva(): void
    {
        Mail::fake();
        $s = Subscriber::create(['email' => 'b@example.com', 'token' => 'tok-b', 'verified_at' => now()]);
        $this->serie->lectoresBeta()->attach($s->id, ['caduca_el' => now()->subDay()]);

        $this->withCookie('subscriber_token', 'tok-b')->get('/narracion/cap-1')->assertNotFound();
        $this->withCookie('subscriber_token', 'tok-b')->post('/narracion/cap-1/nota-beta', ['contenido' => 'x'])->assertForbidden();

        $this->actingAs($this->admin)->post(route('admin.series.beta.send', [$this->serie, $s]))->assertRedirect();

        $this->app['auth']->forgetGuards();
        $this->withCookie('subscriber_token', 'tok-b')->get('/narracion/cap-1')->assertOk()->assertSee('TEXTO-CAP');
        Mail::assertSent(LectorBetaInvitacion::class, 1);
    }

    public function test_las_invitaciones_antiguas_sin_caducidad_siguen_valiendo(): void
    {
        $s = Subscriber::create(['email' => 'v@example.com', 'token' => 'tok-v', 'verified_at' => now()]);
        $this->serie->lectoresBeta()->attach($s->id);

        $this->withCookie('subscriber_token', 'tok-v')->get('/narracion/cap-1')->assertOk();
    }

    public function test_un_solo_beta_no_recibe_avisos_de_publicacion(): void
    {
        Mail::fake();
        Subscriber::create(['email' => 'beta@example.com', 'token' => 'tb', 'verified_at' => now(), 'solo_beta' => true]);
        Subscriber::create(['email' => 'sub@example.com', 'token' => 'ts', 'verified_at' => now()]);
        $this->cap->update(['estado' => 'promocion', 'fecha_publicacion' => now()->subDay()]);

        $this->artisan('narraciones:publicar-programadas')->assertSuccessful();

        Mail::assertSent(NarracionPublicada::class, fn ($m) => $m->hasTo('sub@example.com'));
        Mail::assertNotSent(NarracionPublicada::class, fn ($m) => $m->hasTo('beta@example.com'));
    }

    public function test_borrar_lector_solo_beta_borra_tambien_sus_notas_pero_no_a_un_suscriptor(): void
    {
        $beta = Subscriber::create(['email' => 'beta@example.com', 'token' => 'tb', 'verified_at' => now(), 'solo_beta' => true]);
        $sub = Subscriber::create(['email' => 'sub@example.com', 'token' => 'ts', 'verified_at' => now()]);
        NotaBeta::create(['narracion_id' => $this->cap->id, 'subscriber_id' => $beta->id, 'contenido' => 'x']);

        $this->actingAs($this->admin)->delete(route('admin.lectores-beta.borrar', $sub))->assertForbidden();
        $this->assertDatabaseHas('subscribers', ['id' => $sub->id]);

        $this->actingAs($this->admin)->delete(route('admin.lectores-beta.borrar', $beta))->assertRedirect();
        $this->assertDatabaseMissing('subscribers', ['id' => $beta->id]);
        $this->assertDatabaseCount('notas_beta', 0);
    }

    public function test_solo_el_admin_puede_invitar_o_borrar(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $beta = Subscriber::create(['email' => 'beta@example.com', 'token' => 'tb', 'verified_at' => now(), 'solo_beta' => true]);

        $this->actingAs($editor)->post(route('admin.series.beta.invite', $this->serie), ['email' => 'x@example.com'])->assertForbidden();
        $this->actingAs($editor)->delete(route('admin.lectores-beta.borrar', $beta))->assertForbidden();
    }

    public function test_el_nombre_se_guarda_al_anadir_un_suscriptor_existente(): void
    {
        $s = Subscriber::create(['email' => 'n@example.com', 'token' => 'tn', 'verified_at' => now()]);

        $this->actingAs($this->admin)->post(route('admin.series.beta.add', $this->serie), ['subscriber_id' => $s->id, 'nombre' => 'Nuria'])->assertRedirect();

        $this->assertSame('Nuria', $s->fresh()->nombre);
    }

    public function test_la_pagina_de_la_serie_muestra_caducidad_nombre_y_borrado(): void
    {
        $a = Subscriber::create(['email' => 'a@example.com', 'nombre' => 'Ana', 'token' => 'ta', 'verified_at' => now(), 'solo_beta' => true]);
        $b = Subscriber::create(['email' => 'b@example.com', 'token' => 'tb', 'verified_at' => now()]);
        $this->serie->lectoresBeta()->attach($a->id, ['caduca_el' => now()->addDays(10)]);
        $this->serie->lectoresBeta()->attach($b->id, ['caduca_el' => now()->subDay()]);

        $this->actingAs($this->admin)->get(route('admin.series.show', $this->serie))
            ->assertOk()
            ->assertSee('Ana')
            ->assertSee('solo beta')
            ->assertSee('Borrar lector')
            ->assertSee('Caducada el')
            ->assertSee('Invitar por correo');
    }

    public function test_se_anota_la_primera_y_la_ultima_entrada_del_lector_beta(): void
    {
        $s = Subscriber::create(['email' => 'e@example.com', 'token' => 'te', 'verified_at' => now(), 'solo_beta' => true]);
        $this->serie->lectoresBeta()->attach($s->id, ['caduca_el' => now()->addDays(10)]);

        $this->actingAs($this->admin)->get(route('admin.series.show', $this->serie))->assertSee('Aún no ha entrado');
        auth()->logout();

        $this->get(route('suscripcion.acceder', ['token' => 'te', 'redirect' => 'cap-1']))->assertRedirect();
        $primera = $s->fresh()->primer_acceso_at;
        $this->assertNotNull($primera);

        Carbon::setTestNow(now()->addHour());
        $this->withCookie('subscriber_token', 'te')->get(route('narraciones.show', 'cap-1'))->assertOk();

        $s->refresh();
        $this->assertTrue($s->primer_acceso_at->equalTo($primera));
        $this->assertTrue($s->ultimo_acceso_at->gt($primera));

        $this->actingAs($this->admin)->get(route('admin.series.show', $this->serie))->assertSee('Entró el')->assertDontSee('Aún no ha entrado');
        Carbon::setTestNow();
    }
}
