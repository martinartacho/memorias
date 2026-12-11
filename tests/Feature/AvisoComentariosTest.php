<?php

namespace Tests\Feature;

use App\Mail\ComentarioNuevo;
use App\Models\Narracion;
use App\Models\NarracionComment;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AvisoComentariosTest extends TestCase
{
    use RefreshDatabase;

    private function narracion(User $autor): Narracion
    {
        return Narracion::create([
            'titulo' => 'La fuente',
            'contenido' => '<p>Texto</p>',
            'slug' => 'la-fuente',
            'fecha_publicacion' => now()->subDay(),
            'estado' => 'publicado',
            'user_id' => $autor->id,
            'permiso_lectura' => 'publico',
        ]);
    }

    private function suscriptor(string $email = 'lector@example.com'): Subscriber
    {
        return Subscriber::create(['email' => $email, 'token' => str_repeat('a', 40), 'verified_at' => now()]);
    }

    private function comentar(Narracion $n, Subscriber $s, string $texto = 'Qué recuerdos, gracias')
    {
        return $this->withCookie('subscriber_token', $s->token)
            ->post(route('narraciones.comment', $n->slug), ['contenido' => $texto]);
    }

    public function test_cada_comentario_nuevo_avisa_al_administrador(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        $n = $this->narracion($admin);

        $this->comentar($n, $this->suscriptor())->assertRedirect();

        $this->assertSame(1, NarracionComment::count());
        Mail::assertSent(ComentarioNuevo::class, 1);
        Mail::assertSent(ComentarioNuevo::class, fn ($m) => $m->hasTo('admin@example.com') && $m->comentario->contenido === 'Qué recuerdos, gracias');
    }

    public function test_el_autor_editor_y_los_administradores_reciben_un_aviso_cada_uno_sin_repetir(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        $editor = User::factory()->create(['role' => 'editor', 'email' => 'editor@example.com']);
        User::factory()->create(['role' => 'editor', 'email' => 'otro-editor@example.com']);
        User::factory()->create(['role' => 'lector', 'email' => 'lector-cuenta@example.com']);

        $this->comentar($this->narracion($editor), $this->suscriptor());

        Mail::assertSent(ComentarioNuevo::class, 2);
        Mail::assertSent(ComentarioNuevo::class, fn ($m) => $m->hasTo('admin@example.com'));
        Mail::assertSent(ComentarioNuevo::class, fn ($m) => $m->hasTo('editor@example.com'));
        Mail::assertNotSent(ComentarioNuevo::class, fn ($m) => $m->hasTo('otro-editor@example.com') || $m->hasTo('lector-cuenta@example.com'));
    }

    public function test_si_el_autor_es_tambien_administrador_recibe_un_solo_correo(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);

        $this->comentar($this->narracion($admin), $this->suscriptor());

        Mail::assertSent(ComentarioNuevo::class, 1);
    }

    public function test_un_comentario_rechazado_no_envia_nada(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $n = $this->narracion($admin);
        $s = $this->suscriptor();

        $this->comentar($n, $s, 'ok');
        Mail::assertNothingSent();

        $this->comentar($n, $s);
        $this->comentar($n, $s, 'Un segundo comentario del mismo suscriptor');

        Mail::assertSent(ComentarioNuevo::class, 1);
        $this->assertSame(1, NarracionComment::count());
    }

    public function test_si_el_correo_falla_el_comentario_se_guarda_igualmente(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        $n = $this->narracion($admin);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP caído'));

        $this->comentar($n, $this->suscriptor())->assertRedirect();

        $this->assertSame(1, NarracionComment::count());
    }

    public function test_el_correo_muestra_la_narracion_el_comentario_y_el_enlace(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $n = $this->narracion($admin);
        $comentario = NarracionComment::create([
            'narracion_id' => $n->id,
            'subscriber_id' => $this->suscriptor('ana@example.com')->id,
            'contenido' => 'Me ha emocionado',
        ]);

        $html = (new ComentarioNuevo($comentario))->render();

        $this->assertStringContainsString('La fuente', $html);
        $this->assertStringContainsString('ana@example.com', $html);
        $this->assertStringContainsString('Me ha emocionado', $html);
        $this->assertStringContainsString(route('narraciones.show', $n->slug).'#comentarios', $html);
        $this->assertSame('Nuevo comentario en «La fuente»', (new ComentarioNuevo($comentario))->envelope()->subject);
    }

    public function test_los_comentarios_publicos_no_muestran_ninguna_parte_del_correo(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        $n = $this->narracion($admin);
        $s = $this->suscriptor('secreto.nombre@example.com');

        $this->comentar($n, $s);

        $this->get(route('narraciones.show', $n->slug))->assertOk()
            ->assertSee('Qué recuerdos, gracias')
            ->assertSee('Lector '.$s->id)
            ->assertDontSee('secreto.nombre')
            ->assertDontSee('example.com');
    }
}
