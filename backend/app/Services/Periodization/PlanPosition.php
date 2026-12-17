<?php
namespace App\Services\Periodization;

/**
 * Traduce una semana del plan (1..N) a su lugar en la estructura:
 * macrociclo, bloque, semana dentro del bloque, descarga, test o transición.
 * Puro: solo recibe la "forma" de la plantilla.
 *
 * $shape = [weeks_per_macro, macro_count, transition_weeks,
 *           blocks => [[position, weeks, deload_week], ...]]
 */
final class PlanPosition
{
    public static function cycle(array $shape): int
    {
        return $shape['weeks_per_macro'] + $shape['transition_weeks'];
    }

    public static function totalWeeks(array $shape): int
    {
        return self::cycle($shape) * $shape['macro_count'];
    }

    public static function firstWeekOfMacro(int $macro, array $shape): int
    {
        return ($macro - 1) * self::cycle($shape) + 1;
    }

    public static function at(int $planWeek, array $shape): array
    {
        if ($planWeek < 1 || $planWeek > self::totalWeeks($shape)) {
            throw new \InvalidArgumentException("Semana del plan fuera de rango: $planWeek");
        }
        $cycle = self::cycle($shape);
        $inMacro = ($planWeek - 1) % $cycle + 1;
        $base = [
            'plan_week' => $planWeek, 'macro' => intdiv($planWeek - 1, $cycle) + 1, 'week_in_macro' => $inMacro,
            'is_transition' => false, 'block' => null, 'week_in_block' => null, 'load_weeks' => null,
            'is_deload' => false, 'is_test' => false,
        ];
        if ($inMacro > $shape['weeks_per_macro']) {
            return array_merge($base, ['is_transition' => true]);
        }

        $start = 0;
        foreach ($shape['blocks'] as $b) {
            if ($inMacro <= $start + $b['weeks']) {
                $wb = $inMacro - $start;
                $deload = $b['deload_week'] ?? null;
                return array_merge($base, [
                    'block'         => (int) $b['position'],
                    'week_in_block' => $wb,
                    'load_weeks'    => $deload ? $deload - 1 : $b['weeks'],
                    'is_deload'     => $deload !== null && $wb === $deload,
                    'is_test'       => $inMacro === $shape['weeks_per_macro'],
                ]);
            }
            $start += $b['weeks'];
        }
        // Semanas del macro que no cubre ningún bloque: se tratan como transición.
        return array_merge($base, ['is_transition' => true]);
    }

    /** Semana a la que lleva "Saltar al siguiente bloque", o null si no se puede. */
    public static function skipTarget(array $pos, array $shape): ?int
    {
        if ($pos['is_transition'] || $pos['is_test']) {
            return null;
        }
        $macroStart = ($pos['macro'] - 1) * self::cycle($shape);
        $start = 0;
        $last = array_key_last($shape['blocks']);
        foreach ($shape['blocks'] as $i => $b) {
            if ((int) $b['position'] === (int) $pos['block']) {
                return $i === $last
                    ? $macroStart + $shape['weeks_per_macro']
                    : $macroStart + $start + $b['weeks'] + 1;
            }
            $start += $b['weeks'];
        }
        return null;
    }
}
