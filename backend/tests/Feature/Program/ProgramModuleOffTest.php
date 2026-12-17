<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\User;
use App\Models\UserProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Con el módulo apagado (ningún plan activado) la app se comporta como antes:
 * mismos pedidos, mismas respuestas y ningún dato nuevo creado.
 */
class ProgramModuleOffTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Exercise $press;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Pecho', 'user_id' => null]);
        $this->press = Exercise::create(['user_id' => $this->user->id, 'muscle_group_id' => $group->id, 'name' => 'Press']);
    }

    private function legacyPayload(array $over = []): array
    {
        return array_merge([
            'name' => 'Pecho', 'date' => '2026-12-14', 'notes' => 'ok',
            'sets' => [
                ['exercise_id' => $this->press->id, 'reps' => 8, 'weight' => 60],
                ['exercise_id' => $this->press->id, 'reps' => 6, 'weight' => 65],
            ],
        ], $over);
    }

    public function test_crear_editar_ver_listar_y_borrar_sesiones_como_siempre(): void
    {
        $r = $this->actingAs($this->user)->postJson('/api/workouts', $this->legacyPayload())->assertSuccessful()
            ->assertJsonPath('name', 'Pecho')
            ->assertJsonPath('date', '2026-12-14')
            ->assertJsonPath('type', 'strength')
            ->assertJsonPath('user_program_id', null)
            ->assertJsonCount(2, 'sets')
            ->assertJsonPath('sets.0.set_number', 1)
            ->assertJsonPath('sets.0.volume', fn ($v) => (float) $v === 480.0)
            ->assertJsonPath('sets.1.weight', fn ($v) => (float) $v === 65.0)
            ->assertJsonPath('sets.0.rir', null)
            ->assertJsonPath('sets.0.target_weight', null);
        $id = $r->json('id');

        $this->actingAs($this->user)->putJson("/api/workouts/$id", $this->legacyPayload(['name' => 'Editada']))
            ->assertOk()->assertJsonPath('name', 'Editada')->assertJsonCount(2, 'sets');
        $this->actingAs($this->user)->getJson("/api/workouts/$id")->assertOk()->assertJsonPath('sets.0.exercise.name', 'Press');
        $this->actingAs($this->user)->getJson('/api/workouts')->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($this->user)->deleteJson("/api/workouts/$id")->assertNoContent();
    }

    public function test_una_sesion_de_fuerza_sigue_exigiendo_series(): void
    {
        $this->actingAs($this->user)->postJson('/api/workouts', ['date' => '2026-12-14'])
            ->assertStatus(422)->assertJsonValidationErrors('sets');
    }

    public function test_las_estadisticas_dan_lo_mismo(): void
    {
        $this->actingAs($this->user)->postJson('/api/workouts', $this->legacyPayload())->assertSuccessful();

        $this->actingAs($this->user)->getJson('/api/stats/progression?exercise_id=' . $this->press->id)->assertOk()
            ->assertJsonPath('0.max_weight', fn ($v) => (float) $v === 65.0)
            ->assertJsonPath('0.volume', fn ($v) => (float) $v === 870.0);
        $this->actingAs($this->user)->getJson('/api/stats/calendar')->assertOk()
            ->assertJsonPath('0.date', fn ($v) => str_starts_with($v, '2026-12-14'))
            ->assertJsonPath('0.total_sets', 2);
        $this->actingAs($this->user)->getJson('/api/stats/muscle-distribution')->assertOk()
            ->assertJsonPath('0.muscle_group', 'Pecho');
        // stats/weekly-volume usa DATE_FORMAT (solo MySQL): no se puede probar en SQLite.
    }

    public function test_el_modulo_responde_apagado_y_no_crea_nada(): void
    {
        $exercisesBefore = Exercise::where('user_id', $this->user->id)->count();

        $this->actingAs($this->user)->getJson('/api/program')->assertOk()->assertExactJson(['program' => null]);
        $this->actingAs($this->user)->getJson('/api/program/today')->assertOk()->assertExactJson(['status' => 'off']);
        $this->actingAs($this->user)->getJson('/api/program-templates')->assertOk();

        $this->assertSame($exercisesBefore, Exercise::where('user_id', $this->user->id)->count());
        $this->assertSame(0, UserProgram::count());
        $this->actingAs($this->user)->getJson('/api/exercises')->assertOk()->assertJsonCount($exercisesBefore);
    }
}
