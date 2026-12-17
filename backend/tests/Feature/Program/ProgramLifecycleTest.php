<?php

namespace Tests\Feature\Program;

use App\Models\User;
use App\Models\UserProgram;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramLifecycleTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-04 08:00');
        $this->user = User::factory()->create();
        $this->activate($this->user)->assertCreated();
    }

    private function weekOn(string $date): ?int
    {
        $this->travelTo("$date 08:00");
        return $this->actingAs($this->user)->getJson('/api/program/today')->json('position.plan_week');
    }

    private function act(string $action, array $data = [])
    {
        return $this->actingAs($this->user)->postJson("/api/program/$action", $data);
    }

    public function test_pausar_y_retomar_desde_la_semana_en_que_quedo(): void
    {
        $this->travelTo('2027-01-20 08:00');
        $this->act('pause')->assertOk()->assertJsonPath('program.status', 'paused');
        $this->act('pause')->assertStatus(422);

        $this->travelTo('2027-02-01 08:00');
        $this->actingAs($this->user)->getJson('/api/program/today')->assertJsonPath('status', 'paused');

        $this->travelTo('2027-02-10 08:00');
        $this->act('resume')->assertOk()->assertJsonPath('program.status', 'active');
        $this->assertSame(3, $this->weekOn('2027-02-10'));
        $this->assertSame(4, $this->weekOn('2027-02-15'));
    }

    public function test_saltar_al_siguiente_bloque(): void
    {
        $this->travelTo('2027-01-13 08:00');
        $this->act('skip-block')->assertOk();
        $this->assertSame(5, $this->weekOn('2027-01-13'));
    }

    public function test_desde_el_bloque_3_se_salta_al_test_y_no_mas_alla(): void
    {
        $this->travelTo('2027-03-01 08:00'); // semana 9
        $this->act('skip-block')->assertOk();
        $this->assertSame(12, $this->weekOn('2027-03-01'));
        $this->act('skip-block')->assertStatus(422);
    }

    public function test_mover_el_macrociclo_2_mas_tarde(): void
    {
        $this->travelTo('2027-01-06 08:00');
        $this->act('move', ['macro' => 2, 'start_date' => '2027-04-19'])->assertOk();

        $this->travelTo('2027-04-12 08:00');
        $this->actingAs($this->user)->getJson('/api/program/today')->assertJsonPath('status', 'transition');
        $this->assertSame(14, $this->weekOn('2027-04-19'));
    }

    public function test_mover_el_macrociclo_1_antes_de_empezar_cambia_la_fecha_de_inicio(): void
    {
        $this->travelTo('2026-12-30 08:00');
        $other = User::factory()->create();
        $this->activate($other, '2027-01-04')->assertCreated();

        $this->actingAs($other)->postJson('/api/program/move', ['macro' => 1, 'start_date' => '2027-01-11'])
            ->assertOk()->assertJsonPath('program.start_date', '2027-01-11');
    }

    public function test_no_se_mueve_un_macrociclo_que_ya_empezo(): void
    {
        $this->travelTo('2027-01-06 08:00');
        $this->act('move', ['macro' => 1, 'start_date' => '2027-01-18'])->assertStatus(422);
    }

    public function test_reiniciar_empieza_desde_la_semana_1_este_lunes(): void
    {
        $this->travelTo('2027-01-20 08:00');
        $this->act('restart')->assertOk()->assertJsonPath('program.start_date', '2027-01-18');

        $this->assertSame(['finished', 'active'], UserProgram::where('user_id', $this->user->id)->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, $this->weekOn('2027-01-20'));
    }

    public function test_desactivar_conserva_las_sesiones_y_solo_quita_el_vinculo(): void
    {
        $program = UserProgram::where('user_id', $this->user->id)->first();
        $w = $this->user->workouts()->create(['date' => '2027-01-04', 'user_program_id' => $program->id, 'program_week' => 1]);
        $w->sets()->create(['exercise_id' => $this->exerciseId($this->user, 'Press banca'), 'set_number' => 1, 'reps' => 5, 'weight' => 85]);

        $this->actingAs($this->user)->deleteJson('/api/program')->assertNoContent();

        $w->refresh();
        $this->assertNull($w->user_program_id);
        $this->assertSame(1, $w->sets()->count());
        $this->assertSame('deactivated', $program->fresh()->status);
        $this->actingAs($this->user)->getJson('/api/program')->assertExactJson(['program' => null]);
        $this->actingAs($this->user)->getJson('/api/program/today')->assertExactJson(['status' => 'off']);
        $this->activate($this->user, '2027-01-11')->assertCreated(); // se puede activar otro
    }

    public function test_sin_plan_las_acciones_responden_404(): void
    {
        $nobody = User::factory()->create();
        $this->actingAs($nobody)->postJson('/api/program/pause')->assertNotFound();
        $this->actingAs($nobody)->deleteJson('/api/program')->assertNotFound();
    }

    public function test_mover_un_macrociclo_mas_tarde_y_luego_adelantarlo_cae_en_la_fecha_pedida(): void
    {
        $this->travelTo('2027-01-06 08:00');
        $this->act('move', ['macro' => 2, 'start_date' => '2027-04-19'])->assertOk();
        $this->act('move', ['macro' => 2, 'start_date' => '2027-04-26'])->assertOk();
        $this->act('move', ['macro' => 2, 'start_date' => '2027-04-12'])->assertOk();

        $this->assertSame(13, $this->weekOn('2027-04-05'));
        $this->assertSame(14, $this->weekOn('2027-04-12'));
        $this->assertSame(15, $this->weekOn('2027-04-19'));
        $this->travelTo('2027-04-05 08:00');
        $this->actingAs($this->user)->getJson('/api/program/today')->assertJsonPath('status', 'transition');
    }

    public function test_mover_dos_veces_hacia_adelante_cae_en_la_ultima_fecha(): void
    {
        $this->travelTo('2027-01-06 08:00');
        $this->act('move', ['macro' => 2, 'start_date' => '2027-04-19'])->assertOk();
        $this->act('move', ['macro' => 2, 'start_date' => '2027-04-26'])->assertOk();

        $this->assertSame(13, $this->weekOn('2027-04-19'));
        $this->assertSame(14, $this->weekOn('2027-04-26'));
        $this->assertSame(13, $this->weekOn('2027-04-12'));
    }

    public function test_un_plan_con_el_calendario_terminado_se_cierra_al_activar_otro(): void
    {
        $program = UserProgram::where('user_id', $this->user->id)->first();
        $w = $this->user->workouts()->create(['date' => '2027-01-04', 'user_program_id' => $program->id, 'program_week' => 1]);

        $this->travelTo('2028-01-10 08:00');
        $this->activate($this->user, '2028-01-10')->assertCreated();

        $this->assertSame('finished', $program->fresh()->status);
        $this->assertSame($program->id, $w->fresh()->user_program_id);
    }

    public function test_pausar_saltar_y_mover_un_plan_terminado_responde_422(): void
    {
        $this->travelTo('2028-01-10 08:00');
        $this->act('pause')->assertStatus(422);
        $this->act('skip-block')->assertStatus(422);
        $this->act('move', ['macro' => 2, 'start_date' => '2028-01-17'])->assertStatus(422);
    }

    public function test_retomar_sin_estar_en_pausa_responde_422(): void
    {
        $this->act('resume')->assertStatus(422);
    }
}
