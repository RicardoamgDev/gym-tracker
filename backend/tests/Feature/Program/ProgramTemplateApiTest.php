<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramTemplateApiTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    public function test_la_biblioteca_lista_la_plantilla(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/program-templates')->assertOk()
            ->assertJsonPath('0.slug', 'hibrida-anual')
            ->assertJsonPath('0.training_days_count', 6)
            ->assertJsonPath('0.total_weeks', 52);
    }

    public function test_el_detalle_trae_bloques_dias_items_y_por_que(): void
    {
        $user = User::factory()->create();
        $r = $this->actingAs($user)->getJson('/api/program-templates/' . $this->templateId())->assertOk();

        $this->assertCount(3, $r->json('blocks'));
        $this->assertCount(7, $r->json('days'));
        $this->assertNotEmpty($r->json('days.0.items'));
        $this->assertStringContainsString('Issurin', $r->json('rationale'));
    }

    public function test_maxes_para_activar_sugiere_epley_desde_el_historial(): void
    {
        $user = User::factory()->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $squat = Exercise::create(['user_id' => $user->id, 'muscle_group_id' => $group->id, 'name' => 'Sentadilla']);
        $user->workouts()->create(['date' => '2027-01-02'])
            ->sets()->create(['exercise_id' => $squat->id, 'set_number' => 1, 'reps' => 5, 'weight' => 100]);

        $rows = collect($this->actingAs($user)->getJson('/api/exercise-maxes?template_id=' . $this->templateId())->assertOk()->json());

        $this->assertEqualsCanonicalizing(
            ['Press banca', 'Sentadilla', 'Hang power clean', 'Peso muerto rumano', 'Hip thrust'],
            $rows->pluck('exercise_name')->all(),
        );
        $this->assertSame(116.7, $rows->firstWhere('exercise_name', 'Sentadilla')['epley']);
        $this->assertNull($rows->firstWhere('exercise_name', 'Sentadilla')['one_rm']);
    }

    public function test_registrar_un_1rm_manual_solo_con_ejercicio_propio(): void
    {
        [$ana, $beto] = User::factory()->count(2)->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $squat = Exercise::create(['user_id' => $ana->id, 'muscle_group_id' => $group->id, 'name' => 'Sentadilla']);

        $this->actingAs($ana)->postJson('/api/exercise-maxes', ['exercise_id' => $squat->id, 'one_rm' => 150])
            ->assertCreated()->assertJsonPath('source', 'manual');
        $this->actingAs($beto)->postJson('/api/exercise-maxes', ['exercise_id' => $squat->id, 'one_rm' => 150])
            ->assertStatus(422);
    }

    public function test_el_listado_de_1rm_solo_trae_filas_propias(): void
    {
        [$ana, $beto] = User::factory()->count(2)->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $a = Exercise::create(['user_id' => $ana->id, 'muscle_group_id' => $group->id, 'name' => 'Sentadilla']);
        $b = Exercise::create(['user_id' => $beto->id, 'muscle_group_id' => $group->id, 'name' => 'Sentadilla']);
        $this->actingAs($ana)->postJson('/api/exercise-maxes', ['exercise_id' => $a->id, 'one_rm' => 150])->assertCreated();
        $this->actingAs($beto)->postJson('/api/exercise-maxes', ['exercise_id' => $b->id, 'one_rm' => 90])->assertCreated();

        $rows = $this->actingAs($ana)->getJson('/api/exercise-maxes')->assertOk()->json();
        $this->assertCount(1, $rows);
        $this->assertEquals(150, $rows[0]['one_rm']);
    }
}
