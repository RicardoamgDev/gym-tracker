<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\ExerciseMax;
use App\Models\MuscleGroup;
use App\Models\User;
use App\Models\UserProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramActivationTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    public function test_activa_un_plan_con_sus_1rm_y_crea_los_ejercicios_que_faltan(): void
    {
        $this->travelTo('2027-01-06 10:00');
        $user = User::factory()->create();

        $this->activate($user, '2027-01-11')->assertCreated()
            ->assertJsonPath('program.status', 'active')
            ->assertJsonPath('program.start_date', '2027-01-11')
            ->assertJsonPath('program.state.status', 'not_started');

        $this->assertSame(1, UserProgram::where('user_id', $user->id)->count());
        $this->assertNotNull(Exercise::where('user_id', $user->id)->where('name', 'Hang power clean')->first());
        $this->assertNotNull(Exercise::where('user_id', $user->id)->where('name', 'Squat jump (SJ)')->first());
        $max = ExerciseMax::where('exercise_id', $this->exerciseId($user, 'Sentadilla'))->first();
        $this->assertSame([145.0, 'initial', '2027-01-06'], [$max->one_rm, $max->source, $max->measured_on->format('Y-m-d')]);
    }

    public function test_reusa_un_ejercicio_propio_aunque_cambien_mayusculas_y_acentos(): void
    {
        $this->travelTo('2027-01-04 10:00');
        $user = User::factory()->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $mine = Exercise::create(['user_id' => $user->id, 'muscle_group_id' => $group->id, 'name' => 'sentadilla']);

        $this->activate($user)->assertCreated();

        $this->assertSame(0, Exercise::where('user_id', $user->id)->where('name', 'Sentadilla')->where('id', '!=', $mine->id)->count());
        $this->assertSame($mine->id, ExerciseMax::where('user_id', $user->id)->where('one_rm', 145)->value('exercise_id'));
    }

    public function test_la_fecha_de_inicio_debe_ser_un_lunes_y_no_pasado(): void
    {
        $this->travelTo('2027-01-06 10:00');
        $user = User::factory()->create();

        $this->activate($user, '2027-01-12')->assertStatus(422)->assertJsonValidationErrors('start_date');
        $this->activate($user, '2026-12-28')->assertStatus(422)->assertJsonValidationErrors('start_date');
        $this->activate($user, '2027-01-04')->assertCreated(); // lunes de la semana en curso: vale
    }

    public function test_no_se_pueden_tener_dos_planes_activos(): void
    {
        $this->travelTo('2027-01-04 10:00');
        $user = User::factory()->create();

        $this->activate($user)->assertCreated();
        $this->activate($user)->assertStatus(409);
        $this->assertSame(1, UserProgram::where('user_id', $user->id)->count());
    }

    public function test_el_plan_de_un_usuario_no_lo_ve_otro(): void
    {
        $this->travelTo('2027-01-04 10:00');
        [$ana, $beto] = User::factory()->count(2)->create();
        $this->activate($ana)->assertCreated();

        $this->actingAs($beto)->getJson('/api/program')->assertOk()->assertExactJson(['program' => null]);
    }

    public function test_activar_no_crea_categorias_globales(): void
    {
        $this->travelTo('2027-01-04 10:00');
        $user = User::factory()->create();
        MuscleGroup::where('user_id', null)->where('name', 'Piernas')->delete();
        $globals = MuscleGroup::whereNull('user_id')->count();

        $this->activate($user)->assertCreated();

        $this->assertSame($globals, MuscleGroup::whereNull('user_id')->count());
        $this->assertNotNull(MuscleGroup::where('user_id', $user->id)->where('name', 'Piernas')->first());
        $this->assertSame(0, Exercise::where('user_id', $user->id)->whereDoesntHave('muscleGroup')->count());
    }
}
