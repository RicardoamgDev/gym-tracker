<?php

namespace Tests\Feature\Program;

use App\Models\ExerciseMax;
use App\Models\TemplateItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramWorkoutLinkTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    private User $user;
    private array $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-04 08:00');
        $this->user = User::factory()->create();
        $this->activate($this->user)->assertCreated();
        $this->today = $this->actingAs($this->user)->getJson('/api/program/today')->json();
    }

    private function bench(): array
    {
        return collect($this->today['items'])->firstWhere('exercise_name', 'Press banca');
    }

    private function payload(array $over = []): array
    {
        $b = $this->bench();
        return array_merge([
            'date' => '2027-01-04',
            'user_program_id' => $this->today['program_id'],
            'program_week' => 1,
            'template_day_id' => $this->today['day']['id'],
            'sets' => [[
                'exercise_id' => $b['exercise_id'], 'template_item_id' => $b['template_item_id'],
                'reps' => 5, 'weight' => 85, 'rir' => 2, 'target_weight' => 999,
            ]],
        ], $over);
    }

    public function test_guarda_la_sesion_vinculada_con_objetivos_calculados_por_el_servidor(): void
    {
        $r = $this->actingAs($this->user)->postJson('/api/workouts', $this->payload())->assertCreated();

        $r->assertJsonPath('user_program_id', $this->today['program_id'])
          ->assertJsonPath('program_week', 1)
          ->assertJsonPath('sets.0.rir', 2)
          ->assertJsonPath('sets.0.target_reps', 5)
          ->assertJsonPath('sets.0.target_weight', fn ($v) => (float) $v === 85.0) // no el 999 del cliente
          ->assertJsonPath('sets.0.target_rir', 2)
          ->assertJsonPath('sets.0.target_pct', fn ($v) => (float) $v === 75.0);

        $this->actingAs($this->user)->getJson('/api/program/today')->assertJsonPath('workout_id', $r->json('id'));
    }

    public function test_no_se_puede_vincular_al_plan_de_otro_usuario(): void
    {
        $other = User::factory()->create();
        $b = $this->bench();
        $this->actingAs($other)->postJson('/api/workouts', $this->payload([
            'sets' => [['exercise_id' => $b['exercise_id'], 'reps' => 5, 'weight' => 85]],
        ]))->assertStatus(422);
    }

    public function test_un_item_de_otro_dia_es_rechazado(): void
    {
        $squatItem = TemplateItem::where('exercise_name', 'Sentadilla')->value('id');
        $b = $this->bench();
        $this->actingAs($this->user)->postJson('/api/workouts', $this->payload([
            'sets' => [['exercise_id' => $b['exercise_id'], 'template_item_id' => $squatItem, 'reps' => 5, 'weight' => 85]],
        ]))->assertStatus(422)->assertJsonValidationErrors('sets');
    }

    public function test_sesion_de_actividad_sin_series_pero_con_duracion(): void
    {
        $this->actingAs($this->user)->postJson('/api/workouts', ['type' => 'activity', 'date' => '2027-01-07', 'duration_minutes' => 30])
            ->assertCreated()->assertJsonPath('type', 'activity')->assertJsonCount(0, 'sets');

        $this->actingAs($this->user)->postJson('/api/workouts', ['type' => 'activity', 'date' => '2027-01-07'])
            ->assertStatus(422)->assertJsonValidationErrors('duration_minutes');
    }

    public function test_editar_sin_campos_del_plan_conserva_el_vinculo(): void
    {
        $id = $this->actingAs($this->user)->postJson('/api/workouts', $this->payload())->json('id');
        $b = $this->bench();

        $this->actingAs($this->user)->putJson("/api/workouts/$id", [
            'date' => '2027-01-04', 'name' => 'Editada',
            'sets' => [['exercise_id' => $b['exercise_id'], 'template_item_id' => $b['template_item_id'], 'reps' => 6, 'weight' => 85, 'rir' => 1]],
        ])->assertOk()
          ->assertJsonPath('user_program_id', $this->today['program_id'])
          ->assertJsonPath('sets.0.target_weight', fn ($v) => (float) $v === 85.0);
    }

    public function test_sin_plan_vinculado_el_item_se_ignora(): void
    {
        $b = $this->bench();
        $this->actingAs($this->user)->postJson('/api/workouts', [
            'date' => '2027-01-04',
            'sets' => [['exercise_id' => $b['exercise_id'], 'template_item_id' => $b['template_item_id'], 'reps' => 5, 'weight' => 85]],
        ])->assertCreated()->assertJsonPath('sets.0.template_item_id', null)->assertJsonPath('sets.0.target_weight', null);
    }
    public function test_editar_sin_template_item_id_conserva_los_objetivos(): void
    {
        $id = $this->actingAs($this->user)->postJson('/api/workouts', $this->payload())->json('id');
        $b = $this->bench();

        $this->actingAs($this->user)->putJson("/api/workouts/$id", [
            'date' => '2027-01-04',
            'sets' => [['exercise_id' => $b['exercise_id'], 'reps' => 6, 'weight' => 85]],
        ])->assertOk()
          ->assertJsonPath('sets.0.template_item_id', $b['template_item_id'])
          ->assertJsonPath('sets.0.target_weight', fn ($v) => (float) $v === 85.0)
          ->assertJsonPath('sets.0.target_rir', 2);
    }

    public function test_cambiar_el_1rm_no_altera_los_objetivos_ya_guardados(): void
    {
        $id = $this->actingAs($this->user)->postJson('/api/workouts', $this->payload())->json('id');
        $b = $this->bench();
        ExerciseMax::create([
            'user_id' => $this->user->id, 'exercise_id' => $b['exercise_id'], 'one_rm' => 200,
            'source' => 'manual', 'measured_on' => '2027-01-04',
        ]);

        $this->actingAs($this->user)->putJson("/api/workouts/$id", [
            'date' => '2027-01-04',
            'sets' => [['exercise_id' => $b['exercise_id'], 'template_item_id' => $b['template_item_id'], 'reps' => 5, 'weight' => 90]],
        ])->assertOk()->assertJsonPath('sets.0.target_weight', fn ($v) => (float) $v === 85.0);
    }

    public function test_editar_una_actividad_sin_type_ni_series(): void
    {
        $id = $this->actingAs($this->user)->postJson('/api/workouts', ['type' => 'activity', 'date' => '2027-01-07', 'duration_minutes' => 30])->json('id');
        $this->actingAs($this->user)->putJson("/api/workouts/$id", ['date' => '2027-01-07', 'duration_minutes' => 40])
            ->assertOk()->assertJsonPath('type', 'activity');
    }

    public function test_un_item_con_otro_ejercicio_es_rechazado(): void
    {
        $b = $this->bench();
        $squat = $this->exerciseId($this->user, 'Sentadilla');
        $this->actingAs($this->user)->postJson('/api/workouts', $this->payload([
            'sets' => [['exercise_id' => $squat, 'template_item_id' => $b['template_item_id'], 'reps' => 5, 'weight' => 85]],
        ]))->assertStatus(422)->assertJsonValidationErrors('sets');
    }
}
