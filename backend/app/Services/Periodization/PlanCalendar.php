<?php
namespace App\Services\Periodization;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Fecha ↔ semana del plan. Puro: recibe la fecha de inicio (lunes), los
 * ajustes en orden de creación y el total de semanas.
 *
 *   semana = semana_base(lunes) − Σ shift_weeks (ajustes vigentes a esa fecha)
 *
 * - pause: desde effective_date el plan queda congelado en plan_week.
 * - resume / skip_block / move: desde effective_date se suma shift_weeks.
 * - move con meta.gap_from: entre gap_from y effective_date la semana es la
 *   transición previa (plan_week − 1): el macrociclo empieza más tarde.
 *
 * @phpstan-type Adj array{type:string,plan_week:int,effective_date:string,shift_weeks:int,meta:?array}
 */
final class PlanCalendar
{
    /** @param list<Adj> $adjustments */
    public function __construct(
        private CarbonImmutable $start,
        private array $adjustments,
        private int $totalWeeks,
    ) {
        $this->start = self::monday($start);
    }

    public static function monday(CarbonInterface $d): CarbonImmutable
    {
        return CarbonImmutable::parse($d->format('Y-m-d'))->startOfWeek(CarbonInterface::MONDAY);
    }

    private static function day(CarbonInterface $d): CarbonImmutable
    {
        return CarbonImmutable::parse($d->format('Y-m-d'));
    }

    private function baseWeek(CarbonImmutable $monday): int
    {
        $days = (int) round(($monday->getTimestamp() - $this->start->getTimestamp()) / 86400);
        return (int) floor($days / 7) + 1;
    }

    /** Suma de desplazamientos vigentes en la fecha (ignora pausas). */
    private function shiftAt(CarbonImmutable $d): int
    {
        $shift = 0;
        foreach ($this->adjustments as $a) {
            if ($a['type'] !== 'pause' && self::effective($a)->lte($d)) {
                $shift += (int) $a['shift_weeks'];
            }
        }
        return $shift;
    }

    /** Fecha desde la que rige un ajuste: la pausa su día real; el resto, el lunes de esa semana. */
    private static function effective(array $a): CarbonImmutable
    {
        $d = CarbonImmutable::parse($a['effective_date']);
        return $a['type'] === 'pause' ? $d : self::monday($d);
    }

    /** @return array{status:string,plan_week:?int} status: active | paused | not_started | finished */
    public function weekAt(CarbonInterface $date): array
    {
        $d = self::day($date);
        $paused = null;
        foreach ($this->adjustments as $a) {
            $eff = self::effective($a);
            if ($a['type'] === 'pause') {
                if ($eff->lte($d)) {
                    $paused = (int) $a['plan_week'];
                }
            } elseif ($a['type'] === 'resume') {
                if ($eff->lte($d)) {
                    $paused = null;
                }
            }
        }
        if ($paused !== null) {
            return ['status' => 'paused', 'plan_week' => $paused];
        }
        // Hueco de un "mover": solo cuenta si el plan no está pausado.
        foreach ($this->adjustments as $a) {
            if ($a['type'] !== 'pause' && $a['type'] !== 'resume' && !empty($a['meta']['gap_from'])
                && CarbonImmutable::parse($a['meta']['gap_from'])->lte($d) && self::effective($a)->gt($d)) {
                return ['status' => 'active', 'plan_week' => (int) $a['plan_week'] - 1];
            }
        }

        $week = $this->baseWeek(self::monday($d)) - $this->shiftAt($d);
        if ($week < 1) {
            return ['status' => 'not_started', 'plan_week' => null];
        }
        if ($week > $this->totalWeeks) {
            return ['status' => 'finished', 'plan_week' => null];
        }
        return ['status' => 'active', 'plan_week' => $week];
    }

    /** shift_weeks que debe guardar un ajuste para que ese lunes sea $targetWeek. */
    public function shiftToMake(CarbonImmutable $monday, int $targetWeek): int
    {
        $monday = self::monday($monday);
        return $this->baseWeek($monday) - $this->shiftAt($monday) - $targetWeek;
    }

    /** Primer lunes en que se entrena esa semana, o null si se saltó o no llega. */
    public function mondayOfWeek(int $planWeek): ?CarbonImmutable
    {
        for ($i = 0; $i < $this->totalWeeks * 4; $i++) {
            $m = $this->start->addWeeks($i);
            $at = $this->weekAt($m);
            if ($at['status'] === 'finished') {
                return null;
            }
            if ($at['status'] === 'active' && $at['plan_week'] === $planWeek) {
                return $m;
            }
        }
        return null;
    }
}
