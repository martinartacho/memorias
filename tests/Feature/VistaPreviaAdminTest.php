<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Narracion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VistaPreviaAdminTest extends TestCase
{
    use RefreshDatabase;

    private function narracion(string $slug, string $estado, int $userId, string $fecha): Narracion
    {
        return Narracion::create([
            'titulo' => 'Capítulo '.$slug,
            'contenido' => '<p>'.str_repeat('a ', 400).'TEXTO-COMPLETO-'.$slug.'</p>',
            'slug' => $slug,
            'fecha_publicacion' => $fecha,
            'estado' => $estado,
            'user_id' => $userId,
            'permiso_lectura' => 'publico',
        ]);
    }

    public function test_admin_lee_el_texto_completo_en_promocion_y_con_fecha_futura(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->narracion('en-promo', 'promocion', $admin->id, now()->addWeek()->toDateString());

        $this->actingAs($admin)->get('/narracion/en-promo')
            ->assertOk()
            ->assertSee('TEXTO-COMPLETO-en-promo', false)
            ->assertSee('Vista previa para administración');
    }

    public function test_editor_lee_el_texto_completo_de_sus_borradores_y_promociones(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $this->narracion('mi-borrador', 'borrador', $editor->id, now()->toDateString());
        $this->narracion('mi-promo', 'promocion', $editor->id, now()->addWeek()->toDateString());

        $this->actingAs($editor)->get('/narracion/mi-borrador')->assertOk()->assertSee('TEXTO-COMPLETO-mi-borrador', false);
        $this->actingAs($editor)->get('/narracion/mi-promo')->assertOk()->assertSee('TEXTO-COMPLETO-mi-promo', false);
    }

    public function test_el_visitante_no_ve_el_texto_de_una_promocion(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->narracion('solo-aviso', 'promocion', $admin->id, now()->addWeek()->toDateString());

        $this->get('/narracion/solo-aviso')
            ->assertOk()
            ->assertDontSee('TEXTO-COMPLETO-solo-aviso', false)
            ->assertDontSee('Vista previa para administración');
    }
}
