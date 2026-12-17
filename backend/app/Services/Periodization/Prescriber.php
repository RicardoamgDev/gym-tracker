<?php
namespace App\Services\Periodization;

/**
 * Prescripción de un ítem de la plantilla para una semana concreta. Puro.
 *
 * - Carga (semanas 1..load_weeks): % = A + (B − A) × (semana − 1) / (load_weeks − 1).
 * - Descarga: % = A; series = max(1, floor(series × 0,6)) si deload_rule = scale;
 *   drop la quita; keep no la toca.
 * - kg: percent → 1RM × % redondeado a 2,5; double → último peso (+2,5 si
 *   todas las series llegaron al tope de reps con el RIR pedido); fixed → último peso.
 */
final class Prescriber
{
    public static function round25(float $kg): float
    {
        return round($kg / 2.5) * 2.5;
    }

    public static function prescribe(array $item, array $pos, ?float $oneRm = null, ?array $lastSets = null): ?array
    {
        $rule = $item['deload_rule'] ?? 'scale';
        if ($pos['is_deload'] && $rule === 'drop') {
            return null;
        }

        $sets = isset($item['sets']) ? (int) $item['sets'] : null;
        if ($sets !== null && $pos['is_deload'] && $rule === 'scale') {
            $sets = max(1, intdiv($sets * 6, 10));
        }

        $pct = self::pct($item, $pos);
        $weight = match ($item['progression'] ?? 'none') {
            'percent' => ($oneRm && $pct) ? self::round25($oneRm * $pct / 100) : null,
            'double'  => self::doubleProgression($item, $lastSets, (bool) $pos['is_deload']),
            'fixed'   => self::lastWeight($lastSets),
            default   => null,
        };

        $contacts = null;
        if (($item['role'] ?? null) === 'plyo' && $sets !== null && isset($item['reps_max'])) {
            $contacts = $sets * (int) ($item['reps_max'] ?? 0) * (int) ($item['contacts_per_rep'] ?? 1)
                * (!empty($item['per_side']) ? 2 : 1);
        }

        return [
            'template_item_id' => $item['id'] ?? null,
            'exercise_name'    => $item['exercise_name'],
            'role'             => $item['role'] ?? null,
            'progression'      => $item['progression'] ?? 'none',
            'sets'             => $sets,
            'reps_min'         => $item['reps_min'] ?? null,
            'reps_max'         => $item['reps_max'] ?? null,
            'per_side'         => !empty($item['per_side']),
            'target_pct'       => $pct,
            'target_weight'    => $weight,
            'rir_min'          => $item['rir_min'] ?? null,
            'rir_max'          => $item['rir_max'] ?? null,
            'contacts'         => $contacts,
            'duration_minutes' => $item['duration_minutes'] ?? null,
            'interval_spec'    => $item['interval_spec'] ?? null,
            'note'             => $item['note'] ?? null,
        ];
    }

    public static function pct(array $item, array $pos): ?float
    {
        if (!isset($item['pct_start'])) {
            return null;
        }
        $a = (float) $item['pct_start'];
        $b = isset($item['pct_end']) ? (float) $item['pct_end'] : $a;
        if ($pos['is_deload']) {
            return $a;
        }
        $loadWeeks = max(1, (int) ($pos['load_weeks'] ?? 3));
        $wb = min((int) $pos['week_in_block'], $loadWeeks);
        $steps = max(1, $loadWeeks - 1);
        return round($a + ($b - $a) * ($wb - 1) / $steps, 1);
    }

    private static function lastWeight(?array $last): ?float
    {
        if (!$last) {
            return null;
        }
        return (float) max(array_map(fn ($s) => (float) $s['weight'], $last));
    }

    private static function doubleProgression(array $item, ?array $last, bool $isDeload = false): ?float
    {
        $w = self::lastWeight($last);
        if ($w === null || $isDeload) {
            return $w;
        }
        $top = $item['reps_max'] ?? null;
        $rir = $item['rir_min'] ?? null;
        foreach ($last as $s) {
            if ($top === null || (int) $s['reps'] < $top) {
                return $w;
            }
            if ($rir !== null && ($s['rir'] ?? null) !== null && (int) $s['rir'] < $rir) {
                return $w;
            }
        }
        return $w + 2.5;
    }
}
