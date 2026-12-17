<?php

namespace Tests\Unit\Periodization;

use App\Services\Periodization\Prescriber;
use PHPUnit\Framework\TestCase;

class PrescriberTest extends TestCase
{
    private function pos(int $wb): array
    {
        return ['plan_week' => $wb, 'macro' => 1, 'block' => 1, 'week_in_block' => $wb, 'load_weeks' => 3,
                'is_deload' => $wb === 4, 'is_test' => false, 'is_transition' => false];
    }

    private function squat(array $over = []): array
    {
        return array_merge(['id' => 7, 'exercise_name' => 'Sentadilla', 'role' => 'main', 'progression' => 'percent',
            'deload_rule' => 'scale', 'sets' => 4, 'reps_min' => 5, 'reps_max' => 5,
            'pct_start' => 72, 'pct_end' => 82, 'rir_min' => 2, 'rir_max' => 3], $over);
    }

    public function test_el_porcentaje_sube_en_pasos_iguales_y_vuelve_al_inicio_en_descarga(): void
    {
        $pcts = array_map(fn ($w) => Prescriber::prescribe($this->squat(), $this->pos($w))['target_pct'], [1, 2, 3, 4]);
        $this->assertSame([72.0, 77.0, 82.0, 72.0], $pcts);
        $this->assertSame(88.5, Prescriber::prescribe($this->squat(['pct_start' => 85, 'pct_end' => 92]), $this->pos(2))['target_pct']);
        $this->assertSame(70.0, Prescriber::prescribe($this->squat(['pct_start' => 70, 'pct_end' => null]), $this->pos(3))['target_pct']);
    }

    public function test_kg_desde_el_1rm_redondeado_a_2_5(): void
    {
        $kg = array_map(fn ($w) => Prescriber::prescribe($this->squat(), $this->pos($w), 145.0)['target_weight'], [1, 2, 3]);
        $this->assertSame([105.0, 112.5, 120.0], $kg);
        $this->assertSame(102.5, Prescriber::round25(103.7));
        $this->assertNull(Prescriber::prescribe($this->squat(), $this->pos(1))['target_weight']); // sin 1RM
    }

    public function test_descarga_resta_40_por_ciento_de_series_hacia_abajo_con_minimo_1(): void
    {
        $sets = fn (int $n) => Prescriber::prescribe($this->squat(['sets' => $n]), $this->pos(4))['sets'];
        $this->assertSame([2, 1, 3, 3, 1, 1], [$sets(4), $sets(3), $sets(5), $sets(6), $sets(2), $sets(1)]);
    }

    public function test_reglas_de_descarga_keep_y_drop(): void
    {
        $this->assertNull(Prescriber::prescribe($this->squat(['deload_rule' => 'drop']), $this->pos(4)));
        $this->assertNotNull(Prescriber::prescribe($this->squat(['deload_rule' => 'drop']), $this->pos(3)));
        $this->assertSame(4, Prescriber::prescribe($this->squat(['deload_rule' => 'keep']), $this->pos(4))['sets']);
    }

    public function test_contactos_de_salto_y_su_descarga(): void
    {
        $jump = ['exercise_name' => 'Salto a una pierna', 'role' => 'plyo', 'progression' => 'none', 'deload_rule' => 'scale',
                 'sets' => 3, 'reps_min' => 3, 'reps_max' => 3, 'per_side' => true, 'contacts_per_rep' => 1];
        $this->assertSame(18, Prescriber::prescribe($jump, $this->pos(1))['contacts']);
        $this->assertSame(6, Prescriber::prescribe($jump, $this->pos(4))['contacts']); // 1 serie × 3 × 2 lados
    }

    public function test_doble_progresion(): void
    {
        $acc = ['exercise_name' => 'Remo', 'role' => 'accessory', 'progression' => 'double', 'deload_rule' => 'scale',
                'sets' => 3, 'reps_min' => 8, 'reps_max' => 10, 'rir_min' => 2, 'rir_max' => 2];
        $set = fn ($w, $r, $rir) => ['weight' => $w, 'reps' => $r, 'rir' => $rir];

        $all = [$set(60, 10, 2), $set(60, 10, 2), $set(60, 10, 3)];
        $this->assertSame(62.5, Prescriber::prescribe($acc, $this->pos(1), null, $all)['target_weight']);

        $short = [$set(60, 10, 2), $set(60, 9, 2), $set(60, 10, 2)];
        $this->assertSame(60.0, Prescriber::prescribe($acc, $this->pos(1), null, $short)['target_weight']);

        $hard = [$set(60, 10, 2), $set(60, 10, 1), $set(60, 10, 2)];
        $this->assertSame(60.0, Prescriber::prescribe($acc, $this->pos(1), null, $hard)['target_weight']);

        $this->assertNull(Prescriber::prescribe($acc, $this->pos(1))['target_weight']); // sin historial
    }

    public function test_fixed_usa_el_ultimo_peso(): void
    {
        $belt = ['exercise_name' => 'Belt squat', 'role' => 'main', 'progression' => 'fixed', 'deload_rule' => 'scale',
                 'sets' => 3, 'reps_min' => 6, 'reps_max' => 6, 'rir_min' => 2, 'rir_max' => 2];
        $last = [['weight' => 160, 'reps' => 6, 'rir' => 2], ['weight' => 165, 'reps' => 6, 'rir' => 2]];
        $this->assertSame(165.0, Prescriber::prescribe($belt, $this->pos(1), null, $last)['target_weight']);
    }

    public function test_contactos_nulos_sin_reps_max(): void
    {
        $jump = ['exercise_name' => 'Salto', 'role' => 'plyo', 'progression' => 'none', 'deload_rule' => 'scale', 'sets' => 3];
        $this->assertNull(Prescriber::prescribe($jump, $this->pos(1))['contacts']);
    }

    public function test_doble_progresion_no_sube_en_descarga(): void
    {
        $acc = ['exercise_name' => 'Remo', 'role' => 'accessory', 'progression' => 'double', 'deload_rule' => 'scale',
                'sets' => 3, 'reps_min' => 8, 'reps_max' => 10, 'rir_min' => 2, 'rir_max' => 2];
        $all = [['weight' => 60, 'reps' => 10, 'rir' => 2], ['weight' => 60, 'reps' => 10, 'rir' => 2]];
        $this->assertSame(60.0, Prescriber::prescribe($acc, $this->pos(4), null, $all)['target_weight']);
    }
}
