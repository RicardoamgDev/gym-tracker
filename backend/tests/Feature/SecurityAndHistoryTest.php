<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function exerciseFor(User $user, string $name = 'Press'): Exercise
    {
        $group = MuscleGroup::firstOrCreate(['name' => 'Pecho', 'user_id' => null]);
        return Exercise::create(['user_id' => $user->id, 'muscle_group_id' => $group->id, 'name' => $name]);
    }

    private function workoutPayload(int $exerciseId, string $date, array $sets): array
    {
        return [
            'date' => $date,
            'sets' => array_map(fn ($s) => ['exercise_id' => $exerciseId, 'weight' => $s[0], 'reps' => $s[1]], $sets),
        ];
    }

    public function test_las_categorias_de_un_usuario_no_las_ve_otro(): void
    {
        [$ana, $beto] = User::factory()->count(2)->create();
        MuscleGroup::firstOrCreate(['name' => 'Pecho', 'user_id' => null]);

        $this->actingAs($ana)->postJson('/api/muscle-groups', ['name' => 'Antebrazos'])->assertCreated();

        $this->actingAs($beto)->getJson('/api/muscle-groups')
            ->assertJsonMissing(['name' => 'Antebrazos'])
            ->assertJsonFragment(['name' => 'Pecho']);
        // Beto puede crear su propia "Antebrazos" sin chocar con la de Ana
        $this->actingAs($beto)->postJson('/api/muscle-groups', ['name' => 'Antebrazos'])->assertCreated();
        // Nadie puede repetir una categoría base
        $this->actingAs($beto)->postJson('/api/muscle-groups', ['name' => 'Pecho'])->assertUnprocessable();
    }

    public function test_no_se_puede_crear_ejercicio_en_categoria_ajena(): void
    {
        [$ana, $beto] = User::factory()->count(2)->create();
        $deAna = MuscleGroup::create(['name' => 'Privada', 'user_id' => $ana->id]);

        $this->actingAs($beto)->postJson('/api/exercises', ['name' => 'X', 'muscle_group_id' => $deAna->id])
            ->assertUnprocessable();
    }

    public function test_no_se_puede_guardar_sesion_con_ejercicio_ajeno(): void
    {
        [$ana, $beto] = User::factory()->count(2)->create();
        $deAna = $this->exerciseFor($ana);

        $this->actingAs($beto)->postJson('/api/workouts', $this->workoutPayload($deAna->id, '2026-10-01', [[50, 5]]))
            ->assertUnprocessable();
    }

    public function test_el_login_tiene_limite_de_intentos(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'x@x.com', 'password' => 'mal'])->assertUnprocessable();
        }
        $this->postJson('/api/login', ['email' => 'x@x.com', 'password' => 'mal'])->assertStatus(429);
    }

    public function test_el_historial_va_paginado_y_filtra_por_fecha(): void
    {
        $user = User::factory()->create();
        $ex = $this->exerciseFor($user);
        foreach (['2026-09-01', '2026-10-01', '2026-10-20'] as $d) {
            $this->actingAs($user)->postJson('/api/workouts', $this->workoutPayload($ex->id, $d, [[50, 5]]))->assertSuccessful();
        }

        $this->actingAs($user)->getJson('/api/workouts?per_page=2')
            ->assertJsonPath('total', 3)->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.date', '2026-10-20');
        $this->actingAs($user)->getJson('/api/workouts?from=2026-10-01')->assertJsonPath('total', 2);
        $this->actingAs($user)->getJson('/api/workouts?before=2026-10-01')->assertJsonPath('total', 1);
    }

    public function test_historial_de_ejercicio_con_mejores_marcas(): void
    {
        [$user, $otro] = User::factory()->count(2)->create();
        $ex = $this->exerciseFor($user);
        $this->actingAs($user)->postJson('/api/workouts', $this->workoutPayload($ex->id, '2026-10-01', [[60, 8], [70, 3]]));
        $ultima = $this->actingAs($user)->postJson('/api/workouts', $this->workoutPayload($ex->id, '2026-10-08', [[65, 8]]))->json('id');

        $res = $this->actingAs($user)->getJson("/api/exercises/{$ex->id}/history")->assertOk();
        $res->assertJsonPath('sessions.0.date', '2026-10-08')
            ->assertJsonPath('sessions.0.sets.0.weight', 65)
            ->assertJsonPath('best_weight.weight', 70)
            ->assertJsonPath('best_e1rm.weight', 65); // 65×8 = 82.3 > 70×3 = 77

        // exclude omite la sesión que se edita
        $this->actingAs($user)->getJson("/api/exercises/{$ex->id}/history?exclude={$ultima}")
            ->assertJsonPath('sessions.0.date', '2026-10-01')
            ->assertJsonCount(1, 'sessions');

        $this->actingAs($otro)->getJson("/api/exercises/{$ex->id}/history")->assertForbidden();
    }
}
