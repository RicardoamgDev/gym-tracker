<?php

namespace Tests\Unit\Periodization;

use App\Services\Periodization\PlanPosition;
use PHPUnit\Framework\TestCase;

class PlanPositionTest extends TestCase
{
    private array $shape = [
        'weeks_per_macro' => 12, 'macro_count' => 4, 'transition_weeks' => 1,
        'blocks' => [
            ['position' => 1, 'weeks' => 4, 'deload_week' => 4],
            ['position' => 2, 'weeks' => 4, 'deload_week' => 4],
            ['position' => 3, 'weeks' => 4, 'deload_week' => 4],
        ],
    ];

    public function test_semana_1_es_bloque_1_semana_1_de_carga(): void
    {
        $p = PlanPosition::at(1, $this->shape);
        $this->assertSame([1, 1, 1, false, false, false], [$p['macro'], $p['block'], $p['week_in_block'], $p['is_deload'], $p['is_test'], $p['is_transition']]);
        $this->assertSame(3, $p['load_weeks']);
    }

    public function test_semana_4_es_descarga_y_semana_12_descarga_con_test(): void
    {
        $this->assertTrue(PlanPosition::at(4, $this->shape)['is_deload']);
        $p12 = PlanPosition::at(12, $this->shape);
        $this->assertSame([3, 4, true, true], [$p12['block'], $p12['week_in_block'], $p12['is_deload'], $p12['is_test']]);
    }

    public function test_semanas_de_transicion(): void
    {
        foreach ([13, 26, 39, 52] as $w) {
            $this->assertTrue(PlanPosition::at($w, $this->shape)['is_transition'], "semana $w");
        }
    }

    public function test_el_macro_2_empieza_en_la_semana_14(): void
    {
        $p = PlanPosition::at(14, $this->shape);
        $this->assertSame([2, 1, 1, 1], [$p['macro'], $p['week_in_macro'], $p['block'], $p['week_in_block']]);
        $this->assertTrue(PlanPosition::at(25, $this->shape)['is_test']);
        $this->assertSame(14, PlanPosition::firstWeekOfMacro(2, $this->shape));
        $this->assertSame(52, PlanPosition::totalWeeks($this->shape));
    }

    public function test_destino_al_saltar_bloque(): void
    {
        $target = fn (int $w) => PlanPosition::skipTarget(PlanPosition::at($w, $this->shape), $this->shape);
        $this->assertSame(5, $target(2));
        $this->assertSame(9, $target(6));
        $this->assertSame(12, $target(9));   // desde el bloque 3 va a la semana de test
        $this->assertNull($target(12));      // ya está en el test
        $this->assertNull($target(13));      // transición
        $this->assertSame(18, $target(15));  // macro 2
    }

    public function test_semana_fuera_de_rango_lanza_excepcion(): void
    {
        foreach ([0, 53] as $w) {
            try {
                PlanPosition::at($w, $this->shape);
                $this->fail("semana $w debió fallar");
            } catch (\InvalidArgumentException $e) {
                $this->assertTrue(true);
            }
        }
    }
}
