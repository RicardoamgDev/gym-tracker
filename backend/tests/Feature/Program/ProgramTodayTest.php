<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramTodayTest extends TestCase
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

    private function today(string $date): array
    {
        return $this->actingAs($this->user)->getJson("/api/program/today?date=$date")->assertOk()->json();
    }

    private function item(array $today, string $name): ?array
    {
        return collect($today['items'])->firstWhere('exercise_name', $name);
    }

    public function test_lunes_de_la_semana_1_sugiere_upper_a_con_sus_kg(): void
    {
        $t = $this->today('2027-01-04');
        $this->assertEquals(['session', 'Upper A', 1, 1], [$t['status'], $t['day']['name'], $t['position']['block'], $t['position']['week_in_block']]);

        $bench = $this->item($t, 'Press banca'); // 112 × 75 % = 84 → 85
        $this->assertEquals([4, 5, 75.0, 85.0, 2, 3], [$bench['sets'], $bench['reps_max'], $bench['target_pct'], $bench['target_weight'], $bench['rir_min'], $bench['rir_max']]);
        $this->assertEquals($this->exerciseId($this->user, 'Press banca'), $bench['exercise_id']);
    }

    public function test_martes_lower_a_con_sentadilla_y_contactos(): void
    {
        $t = $this->today('2027-01-05');
        $this->assertEquals(105.0, $this->item($t, 'Sentadilla')['target_weight']); // 145 × 72 %
        $this->assertEquals(39, collect($t['items'])->sum('contacts'));
    }

    public function test_domingo_descanso_y_semana_13_transicion(): void
    {
        $this->assertEquals('rest', $this->today('2027-01-10')['status']);
        $this->assertEquals('transition', $this->today('2027-03-29')['status']);
    }

    public function test_semana_de_descarga(): void
    {
        $bench = $this->item($this->today('2027-01-25'), 'Press banca');
        $this->assertEquals([2, 75.0, 85.0], [$bench['sets'], $bench['target_pct'], $bench['target_weight']]);

        $friday = $this->today('2027-01-29');
        $this->assertNull($this->item($friday, 'HIIT en bici'));
        $this->assertNotNull($this->item($friday, 'Básquet'));
        $this->assertNotNull($this->item($this->today('2027-01-28'), 'Zona 2 en bici'));
    }

    public function test_el_1rm_nuevo_se_usa_recien_en_el_macrociclo_siguiente(): void
    {
        $this->travelTo('2027-01-12 08:00');
        $this->actingAs($this->user)->postJson('/api/exercise-maxes', [
            'exercise_id' => $this->exerciseId($this->user, 'Sentadilla'), 'one_rm' => 160, 'measured_on' => '2027-01-12',
        ])->assertCreated();

        $this->assertEquals(112.5, $this->item($this->today('2027-01-12'), 'Sentadilla')['target_weight']); // 145 × 77 %
        $this->assertEquals(115.0, $this->item($this->today('2027-04-06'), 'Sentadilla')['target_weight']); // 160 × 72 %
    }

    public function test_sin_1rm_se_estima_con_epley_desde_el_historial(): void
    {
        $this->travelTo('2027-01-04 08:00');
        $other = User::factory()->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $squat = Exercise::create(['user_id' => $other->id, 'muscle_group_id' => $group->id, 'name' => 'Sentadilla']);
        $w = $other->workouts()->create(['date' => '2027-01-02']);
        $w->sets()->create(['exercise_id' => $squat->id, 'set_number' => 1, 'reps' => 5, 'weight' => 100]); // e1RM 116,7

        $this->activate($other, '2027-01-04', [['exercise_name' => 'Press banca', 'one_rm' => 100]])->assertCreated();
        $t = $this->actingAs($other)->getJson('/api/program/today?date=2027-01-05')->json();

        $this->assertEquals(85.0, $this->item($t, 'Sentadilla')['target_weight']); // 116,7 × 72 % = 84 → 85
    }

    public function test_la_semana_completa(): void
    {
        $w = $this->actingAs($this->user)->getJson('/api/program/weeks/1')->assertOk()->json();
        $this->assertEquals(['2027-01-04', 7], [$w['monday'], count($w['days'])]);
        $this->assertEquals('2027-01-09', $w['days'][5]['date']);
        $this->actingAs($this->user)->getJson('/api/program/weeks/53')->assertNotFound();
    }

    public function test_sin_plan_today_responde_off(): void
    {
        $nobody = User::factory()->create();
        $this->actingAs($nobody)->getJson('/api/program/today')->assertOk()->assertExactJson(['status' => 'off']);
    }

    public function test_la_cabecera_x_local_date_corrige_el_dia_del_usuario(): void
    {
        $this->travelTo('2027-01-05 02:00'); // en UTC ya es martes; en UTC-3 sigue siendo lunes
        $r = $this->actingAs($this->user)->withHeader('X-Local-Date', '2027-01-04')->getJson('/api/program/today')->assertOk();
        $this->assertSame(['2027-01-04', 'Upper A'], [$r->json('date'), $r->json('day.name')]);
    }

    public function test_una_x_local_date_fuera_de_rango_o_invalida_se_ignora(): void
    {
        $this->travelTo('2027-01-05 02:00');
        $this->actingAs($this->user)->withHeader('X-Local-Date', '2027-01-20')->getJson('/api/program/today')->assertJsonPath('date', '2027-01-05');
        $this->actingAs($this->user)->withHeader('X-Local-Date', 'basura')->getJson('/api/program/today')->assertJsonPath('date', '2027-01-05');
    }
}
