<?php

namespace Tests\Unit\Periodization;

use App\Services\Periodization\PlanCalendar;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class PlanCalendarTest extends TestCase
{
    private function cal(array $adj = []): PlanCalendar
    {
        return new PlanCalendar(CarbonImmutable::parse('2027-01-04'), $adj, 52);
    }

    private function week(PlanCalendar $c, string $date): array
    {
        return $c->weekAt(CarbonImmutable::parse($date));
    }

    private function adj(string $type, int $week, string $eff, int $shift, ?array $meta = null): array
    {
        return ['type' => $type, 'plan_week' => $week, 'effective_date' => $eff, 'shift_weeks' => $shift, 'meta' => $meta];
    }

    public function test_semanas_desde_el_inicio(): void
    {
        $c = $this->cal();
        $this->assertSame(['status' => 'active', 'plan_week' => 1], $this->week($c, '2027-01-04'));
        $this->assertSame(1, $this->week($c, '2027-01-10')['plan_week']); // domingo
        $this->assertSame(2, $this->week($c, '2027-01-11')['plan_week']);
        $this->assertSame('not_started', $this->week($c, '2027-01-03')['status']);
        $this->assertSame('finished', $this->week($c, '2028-01-03')['status']); // semana 53
    }

    public function test_pausa_congela_la_semana(): void
    {
        $c = $this->cal([$this->adj('pause', 3, '2027-01-20', 0)]);
        $this->assertSame(['status' => 'active', 'plan_week' => 3], $this->week($c, '2027-01-19'));
        $this->assertSame(['status' => 'paused', 'plan_week' => 3], $this->week($c, '2027-01-20'));
        $this->assertSame(['status' => 'paused', 'plan_week' => 3], $this->week($c, '2027-03-01'));
    }

    public function test_retomar_reinicia_la_semana_pausada_desde_su_lunes(): void
    {
        $paused = $this->cal([$this->adj('pause', 3, '2027-01-20', 0)]);
        $shift = $paused->shiftToMake(CarbonImmutable::parse('2027-02-08'), 3);
        $this->assertSame(3, $shift);

        $c = $this->cal([$this->adj('pause', 3, '2027-01-20', 0), $this->adj('resume', 3, '2027-02-08', $shift)]);
        $this->assertSame('paused', $this->week($c, '2027-02-07')['status']);
        $this->assertSame(['status' => 'active', 'plan_week' => 3], $this->week($c, '2027-02-10'));
        $this->assertSame(4, $this->week($c, '2027-02-15')['plan_week']);
    }

    public function test_retomar_en_la_misma_semana_no_corre_nada(): void
    {
        $paused = $this->cal([$this->adj('pause', 3, '2027-01-20', 0)]);
        $this->assertSame(0, $paused->shiftToMake(CarbonImmutable::parse('2027-01-18'), 3));
    }

    public function test_saltar_bloque(): void
    {
        $shift = $this->cal()->shiftToMake(CarbonImmutable::parse('2027-01-11'), 5);
        $this->assertSame(-3, $shift);
        $c = $this->cal([$this->adj('skip_block', 5, '2027-01-11', $shift)]);
        $this->assertSame(5, $this->week($c, '2027-01-13')['plan_week']);
        $this->assertSame(6, $this->week($c, '2027-01-18')['plan_week']);
    }

    public function test_mover_un_macrociclo_mas_tarde_alarga_la_transicion(): void
    {
        $this->assertSame('2027-04-05', $this->cal()->mondayOfWeek(14)->format('Y-m-d'));
        $shift = $this->cal()->shiftToMake(CarbonImmutable::parse('2027-04-19'), 14);
        $this->assertSame(2, $shift);

        $c = $this->cal([$this->adj('move', 14, '2027-04-19', $shift, ['gap_from' => '2027-04-05'])]);
        $this->assertSame(13, $this->week($c, '2027-03-29')['plan_week']);
        $this->assertSame(13, $this->week($c, '2027-04-05')['plan_week']);
        $this->assertSame(13, $this->week($c, '2027-04-12')['plan_week']);
        $this->assertSame(14, $this->week($c, '2027-04-19')['plan_week']);
        $this->assertSame('2027-04-19', $c->mondayOfWeek(14)->format('Y-m-d'));
    }

    public function test_mover_un_macrociclo_antes_acorta_la_transicion(): void
    {
        $shift = $this->cal()->shiftToMake(CarbonImmutable::parse('2027-03-29'), 14);
        $c = $this->cal([$this->adj('move', 14, '2027-03-29', $shift)]);
        $this->assertSame(14, $this->week($c, '2027-03-29')['plan_week']);
    }
}
