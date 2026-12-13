<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\LectorBetaInvitacion;
use App\Models\Narracion;
use App\Models\Serie;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LectorBetaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Serie $serie;

    private Narracion $publicado;

    private Narracion $promo;

    private Narracion $borrador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->serie = Serie::create(['titulo' => 'Linaje', 'ordenada' => true]);
        $this->publicado = $this->cap('cap-uno', 'publicado', now()->subWeek());
        $this->promo = $this->cap('cap-dos', 'promocion', now()->addWeeks(3), $this->publicado->id);
        $this->borrador = $this->cap('cap-tres', 'borrador', now()->addWeeks(4), $this->promo->id);
    }

    private function cap(string $slug, string $estado, $fecha, ?int $after = null, ?int $serieId = null): Narracion
    {
        return Narracion::create([
            'titulo' => 'Capítulo '.$slug,
            'contenido' => '<p>'.str_repeat('a ', 400).'TEXTO-'.$slug.'</p>',
            'slug' => $slug,
            'fecha_publicacion' => $fecha,
            'estado' => $estado,
            'user_id' => $this->admin->id,
            'permiso_lectura' => 'publico',
            'serie_id' => $serieId ?? $this->serie->id,
            'after_id' => $after,
        ]);
    }

    private function lector(string $email = 'beta@example.com', bool $verificado = true): Subscriber
    {
        return Subscriber::create(['email' => $email, 'token' => 'tok-'.$email, 'verified_at' => $verificado ? now() : null]);
    }

    public function test_el_lector_beta_lee_los_capitulos_en_promocion_de_su_serie(): void
    {
        $sub = $this->lector();
        $this->serie->lectoresBeta()->attach($sub->id);

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', $this->promo->slug))
            ->assertOk()
            ->assertSee('TEXTO-cap-dos', false)
            ->assertSee('Lectura anticipada · lector beta');
    }

    public function test_el_lector_beta_no_lee_borradores_ni_capitulos_de_otras_series(): void
    {
        $sub = $this->lector();
        $this->serie->lectoresBeta()->attach($sub->id);
        $otra = Serie::create(['titulo' => 'Otra', 'ordenada' => true]);
        $ajena = $this->cap('otra-promo', 'promocion', now()->addWeeks(2), null, $otra->id);

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', $this->borrador->slug))->assertNotFound();
        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', $ajena->slug))
            ->assertOk()->assertDontSee('TEXTO-otra-promo', false)->assertDontSee('lector beta');
    }

    public function test_un_suscriptor_normal_o_sin_verificar_no_lee_el_texto(): void
    {
        $normal = $this->lector('normal@example.com');
        $sinVerificar = $this->lector('pendiente@example.com', false);
        $this->serie->lectoresBeta()->attach($sinVerificar->id);

        $this->withCookie('subscriber_token', $normal->token)->get(route('narraciones.show', $this->promo->slug))
            ->assertOk()->assertDontSee('TEXTO-cap-dos', false);
        $this->withCookie('subscriber_token', $sinVerificar->token)->get(route('narraciones.show', $this->promo->slug))
            ->assertOk()->assertDontSee('TEXTO-cap-dos', false);
        $this->get(route('narraciones.show', $this->promo->slug))->assertOk()->assertDontSee('TEXTO-cap-dos', false);
    }

    public function test_leer_como_beta_no_suma_lecturas(): void
    {
        $sub = $this->lector();
        $this->serie->lectoresBeta()->attach($sub->id);

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', $this->promo->slug))->assertOk();

        $this->assertSame(0, (int) $this->promo->fresh()->count_read);
    }

    public function test_la_pagina_de_la_serie_ofrece_la_lectura_anticipada_solo_al_beta(): void
    {
        $sub = $this->lector();
        $normal = $this->lector('normal@example.com');
        $this->serie->lectoresBeta()->attach($sub->id);
        $segundo = $this->cap('cap-publicado-2', 'publicado', now()->subDay(), $this->publicado->id);

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.serie', $this->publicado->slug))
            ->assertOk()->assertSee('Lectura anticipada')->assertSee(route('narraciones.show', $this->promo->slug), false);
        $this->withCookie('subscriber_token', $normal->token)->get(route('narraciones.serie', $this->publicado->slug))
            ->assertOk()->assertDontSee('Lectura anticipada');
        $this->assertNotNull($segundo->id);
    }

    public function test_el_admin_gestiona_los_lectores_beta(): void
    {
        $sub = $this->lector();

        $this->actingAs($this->admin)->get(route('admin.series.show', $this->serie))->assertOk()->assertSee('beta@example.com');
        $this->actingAs($this->admin)->post(route('admin.series.beta.add', $this->serie), ['subscriber_id' => $sub->id])->assertRedirect();
        $this->assertTrue($this->serie->lectoresBeta()->whereKey($sub->id)->exists());

        $this->actingAs($this->admin)->delete(route('admin.series.beta.remove', [$this->serie, $sub]))->assertRedirect();
        $this->assertFalse($this->serie->lectoresBeta()->whereKey($sub->id)->exists());
    }

    public function test_un_editor_no_ve_ni_gestiona_los_lectores_beta(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $sub = $this->lector();
        $this->serie->narraciones()->update(['user_id' => $editor->id]);

        $this->actingAs($editor)->get(route('admin.series.show', $this->serie))->assertOk()->assertDontSee('beta@example.com')->assertDontSee('Lectores beta');
        $this->actingAs($editor)->post(route('admin.series.beta.add', $this->serie), ['subscriber_id' => $sub->id])->assertForbidden();
    }

    public function test_borrar_la_serie_o_el_suscriptor_limpia_la_tabla_pivot(): void
    {
        $sub = $this->lector();
        $this->serie->lectoresBeta()->attach($sub->id);

        $sub->delete();

        $this->assertDatabaseCount('serie_lector_beta', 0);
    }

    public function test_el_admin_ve_el_enlace_personal_y_puede_enviarlo_por_correo(): void
    {
        Mail::fake();
        $sub = $this->lector();
        $this->serie->lectoresBeta()->attach($sub->id);
        $enlace = route('suscripcion.acceder', ['token' => $sub->token, 'serie' => $this->publicado->slug]);

        $this->actingAs($this->admin)->get(route('admin.series.show', $this->serie))
            ->assertOk()->assertSee('Copiar enlace')->assertSee($enlace, false);

        $this->actingAs($this->admin)->post(route('admin.series.beta.send', [$this->serie, $sub]))->assertRedirect();

        Mail::assertSent(LectorBetaInvitacion::class, fn ($m) => $m->hasTo('beta@example.com') && $m->enlace === $enlace);
    }

    public function test_el_enlace_personal_deja_la_cookie_y_lleva_a_la_serie(): void
    {
        $sub = $this->lector();
        $this->serie->lectoresBeta()->attach($sub->id);
        $this->cap('cap-dos-publicado', 'publicado', now()->subDay(), $this->publicado->id);

        $this->get(route('suscripcion.acceder', ['token' => $sub->token, 'serie' => $this->publicado->slug]))
            ->assertRedirect(route('narraciones.serie', $this->publicado->slug))
            ->assertCookie('subscriber_token');
    }

    public function test_solo_el_admin_envia_la_invitacion_y_solo_a_lectores_de_esa_serie(): void
    {
        Mail::fake();
        $sub = $this->lector();
        $editor = User::factory()->create(['role' => 'editor']);

        $this->actingAs($this->admin)->post(route('admin.series.beta.send', [$this->serie, $sub]))->assertNotFound();
        $this->serie->lectoresBeta()->attach($sub->id);
        $this->serie->narraciones()->update(['user_id' => $editor->id]);
        $this->actingAs($editor)->post(route('admin.series.beta.send', [$this->serie, $sub]))->assertForbidden();

        Mail::assertNothingSent();
    }

    public function test_series_muestra_el_acceso_a_lectura_anticipada_solo_al_beta(): void
    {
        $sub = $this->lector();
        $this->serie->lectoresBeta()->attach($sub->id);
        $this->cap('cap-dos-publicado', 'publicado', now()->subDay(), $this->publicado->id);

        $this->get('/series')->assertOk()->assertDontSee('Lectura anticipada');
        $this->withCookie('subscriber_token', $sub->token)->get('/series')->assertOk()->assertSee('Lectura anticipada');
    }

    public function test_el_lector_de_un_capitulo_solo_lee_ese_capitulo(): void
    {
        $sub = $this->lector();
        $otro = $this->cap('cap-otro', 'promocion', now()->addWeeks(5), $this->promo->id);
        $this->promo->lectoresBeta()->attach($sub->id);

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', $this->promo->slug))
            ->assertOk()->assertSee('TEXTO-cap-dos', false)->assertSee('Lectura anticipada · lector beta');
        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', $otro->slug))
            ->assertOk()->assertDontSee('TEXTO-cap-otro', false);
    }

    public function test_el_lector_de_un_capitulo_no_lo_lee_si_esta_en_borrador(): void
    {
        $sub = $this->lector();
        $this->borrador->lectoresBeta()->attach($sub->id);

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', $this->borrador->slug))->assertNotFound();
    }

    public function test_el_lector_de_una_narracion_suelta_la_lee_en_promocion(): void
    {
        $sub = $this->lector();
        $suelta = Narracion::create([
            'titulo' => 'Suelta', 'contenido' => '<p>'.str_repeat('a ', 400).'TEXTO-suelta</p>', 'slug' => 'suelta',
            'fecha_publicacion' => now()->addWeek(), 'estado' => 'promocion', 'user_id' => $this->admin->id, 'permiso_lectura' => 'publico',
        ]);
        $suelta->lectoresBeta()->attach($sub->id);

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.show', $suelta->slug))
            ->assertOk()->assertSee('TEXTO-suelta', false);
    }

    public function test_la_serie_muestra_al_lector_de_capitulo_solo_su_capitulo_anticipado(): void
    {
        $sub = $this->lector();
        $otro = $this->cap('cap-otro', 'promocion', now()->addWeeks(5), $this->promo->id);
        $this->cap('cap-dos-publicado', 'publicado', now()->subDay(), $this->publicado->id);
        $this->promo->lectoresBeta()->attach($sub->id);

        $this->withCookie('subscriber_token', $sub->token)->get(route('narraciones.serie', $this->publicado->slug))
            ->assertOk()->assertSee('Lectura anticipada')
            ->assertSee(route('narraciones.show', $this->promo->slug), false)
            ->assertDontSee(route('narraciones.show', $otro->slug), false);
    }

    public function test_el_admin_anade_un_lector_a_un_capitulo_y_le_envia_el_enlace_directo(): void
    {
        Mail::fake();
        $sub = $this->lector();

        $this->actingAs($this->admin)->post(route('admin.series.beta.add', $this->serie), ['subscriber_id' => $sub->id, 'narracion_id' => $this->promo->id])->assertRedirect();
        $this->assertTrue($this->promo->lectoresBeta()->whereKey($sub->id)->exists());
        $this->assertFalse($this->serie->lectoresBeta()->whereKey($sub->id)->exists());

        $enlace = route('suscripcion.acceder', ['token' => $sub->token, 'redirect' => $this->promo->slug]);
        $this->actingAs($this->admin)->get(route('admin.series.show', $this->serie))->assertOk()->assertSee($enlace, false)->assertSee('Solo: '.$this->promo->titulo);

        $this->actingAs($this->admin)->post(route('admin.narraciones.beta.send', [$this->promo->id, $sub]))->assertRedirect();
        Mail::assertSent(LectorBetaInvitacion::class, fn ($m) => $m->esCapitulo && $m->enlace === $enlace);

        $this->actingAs($this->admin)->delete(route('admin.narraciones.beta.remove', [$this->promo->id, $sub]))->assertRedirect();
        $this->assertFalse($this->promo->lectoresBeta()->whereKey($sub->id)->exists());
    }

    public function test_solo_se_pueden_asignar_capitulos_en_promocion_de_esa_serie(): void
    {
        $sub = $this->lector();

        $this->actingAs($this->admin)->post(route('admin.series.beta.add', $this->serie), ['subscriber_id' => $sub->id, 'narracion_id' => $this->borrador->id])->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.series.beta.add', $this->serie), ['subscriber_id' => $sub->id, 'narracion_id' => $this->publicado->id])->assertNotFound();
    }

    public function test_el_editor_no_gestiona_lectores_de_capitulo_y_el_admin_los_ve_en_el_editor(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $sub = $this->lector();

        $this->actingAs($editor)->post(route('admin.narraciones.beta.add', $this->promo->id), ['subscriber_id' => $sub->id])->assertForbidden();

        $this->promo->lectoresBeta()->attach($sub->id);
        $this->actingAs($this->admin)->get(route('admin.narraciones.edit', $this->promo->slug))->assertOk()->assertSee('Lectores beta de este texto')->assertSee('beta@example.com');
    }
}
