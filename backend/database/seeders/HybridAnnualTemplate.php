<?php
namespace Database\Seeders;

use App\Models\ProgramTemplate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Plantilla "Periodización híbrida anual": 4 macrociclos de 12 semanas
 * (acumulación, transformación, realización) con 1 semana de transición.
 *
 * install() es idempotente: si la plantilla ya existe solo actualiza sus
 * textos; nunca recrea los ítems, porque workout_sets apunta a sus ids.
 */
class HybridAnnualTemplate
{
    public const SLUG = 'hibrida-anual';

    public static function install(): ProgramTemplate
    {
        $d = self::data();

        return DB::transaction(function () use ($d) {
            $tpl = ProgramTemplate::firstOrNew(['slug' => $d['slug']]);
            $isNew = !$tpl->exists;
            $tpl->fill(Arr::only($d, ['name', 'description', 'rationale', 'weeks_per_macro', 'macro_count', 'transition_weeks']))->save();
            if (!$isNew) {
                return $tpl;
            }

            $blocks = [];
            foreach ($d['blocks'] as $b) {
                $blocks[$b['position']] = $tpl->blocks()->create($b);
            }
            foreach ($d['days'] as $day) {
                $items = $day['items'] ?? [];
                unset($day['items']);
                $dayModel = $tpl->days()->create($day);
                foreach ($items as $i => $item) {
                    $perBlock = $item['blocks'];
                    unset($item['blocks']);
                    foreach ($perBlock as $blockPos => $rx) {
                        $dayModel->items()->create(array_merge($item, $rx, [
                            'template_block_id' => $blocks[$blockPos]->id,
                            'position'          => $i + 1,
                        ]));
                    }
                }
            }
            return $tpl;
        });
    }

    /** Series × reps, % [inicio, fin] y RIR [mín, máx]; omite lo que no aplica. */
    private static function rx(int $sets, int|array $reps, ?array $pct = null, ?array $rir = null, ?string $note = null): array
    {
        $reps = (array) $reps;
        return array_filter([
            'sets'      => $sets,
            'reps_min'  => $reps[0],
            'reps_max'  => $reps[1] ?? $reps[0],
            'pct_start' => $pct[0] ?? null,
            'pct_end'   => $pct[1] ?? null,
            'rir_min'   => $rir[0] ?? null,
            'rir_max'   => $rir[1] ?? ($rir[0] ?? null),
            'note'      => $note,
        ], fn ($v) => $v !== null);
    }

    /** La misma prescripción en los 3 bloques. */
    private static function same(array $rx): array
    {
        return [1 => $rx, 2 => $rx, 3 => $rx];
    }

    private static function item(string $name, ?string $group, string $role, string $progression, array $blocks, array $extra = []): array
    {
        return array_merge([
            'exercise_name' => $name,
            'muscle_group'  => $group,
            'role'          => $role,
            'progression'   => $progression,
            'deload_rule'   => 'scale',
            'blocks'        => $blocks,
        ], $extra);
    }

    public static function data(): array
    {
        $mainRir = [1 => [2, 3], 2 => [1, 2], 3 => [2]];
        $plyo = fn (string $name, array $blocks, array $extra = []) =>
            self::item($name, 'Piernas', 'plyo', 'none', $blocks, array_merge(['contacts_per_rep' => 1], $extra));
        $basket = self::item('Básquet', null, 'other', 'none', self::same(['duration_minutes' => 60]), ['deload_rule' => 'keep']);
        $hangClean = self::item('Hang power clean', 'Piernas', 'main', 'percent', [
            1 => self::rx(5, 3, [80, 85], $mainRir[1]),
            2 => self::rx(5, 2, [85, 90], $mainRir[2]),
            3 => self::rx(6, [1, 2], [90, 95], $mainRir[3]),
        ]);

        $upperA = [
            self::item('Press banca', 'Pecho', 'main', 'percent', [
                1 => self::rx(4, 5, [75, 82], $mainRir[1]),
                2 => self::rx(4, 3, [85, 90], $mainRir[2]),
                3 => self::rx(3, 2, [90, 95], $mainRir[3]),
            ], ['note' => 'Pesada']),
            self::item('Press inclinado', 'Pecho', 'accessory', 'double', self::same(self::rx(3, [6, 8], null, [2]))),
            self::item('Dominadas', 'Espalda', 'accessory', 'double', [
                1 => self::rx(3, 4, null, null, 'Negativas de 4 s'),
                2 => self::rx(4, [4, 5]),
                3 => self::rx(3, 6, null, null, 'O con lastre'),
            ]),
            self::item('Remo en máquina', 'Espalda', 'accessory', 'double', self::same(self::rx(3, [8, 10], null, [2]))),
            self::item('Extensión de tríceps sobre la cabeza', 'Tríceps', 'accessory', 'double', self::same(self::rx(3, [10, 12], null, [1, 2]))),
            self::item('Curl de bíceps', 'Bíceps', 'accessory', 'double', self::same(self::rx(3, [10, 12], null, [1, 2]))),
            $basket,
        ];

        $lowerA = [
            $plyo('Squat jump (SJ)', [1 => self::rx(3, 3), 2 => self::rx(3, 3)]),
            $plyo('CMJ', [1 => self::rx(3, 3), 2 => self::rx(4, 3), 3 => self::rx(3, 3)]),
            $plyo('Salto largo', [1 => self::rx(3, 3), 2 => self::rx(4, 3), 3 => self::rx(3, 3)]),
            $plyo('Drop jump 30 cm', [1 => self::rx(3, 4), 2 => self::rx(4, 4)]),
            $plyo('Drop jump 40 cm', [3 => self::rx(4, 3)]),
            $plyo('Pogos', [2 => self::rx(1, 8)]),
            $hangClean,
            self::item('Sentadilla', 'Piernas', 'main', 'percent', [
                1 => self::rx(4, 5, [72, 82], $mainRir[1]),
                2 => self::rx(4, 3, [85, 92], $mainRir[2]),
                3 => self::rx(3, 2, [90, 95], $mainRir[3], '+ 2 CMJ tras cada serie'),
            ]),
            self::item('Peso muerto rumano', 'Piernas', 'main', 'percent', [
                1 => self::rx(3, 6, [78, 84], $mainRir[1]),
                2 => self::rx(3, 5, [85, 90], $mainRir[2]),
                3 => self::rx(2, 5, [85], $mainRir[3]),
            ]),
            self::item('Extensión lumbar a 45°', 'Espalda', 'accessory', 'double', self::same(self::rx(2, [10, 15], null, [2]))),
            self::item('Elevación de talones', 'Pantorrillas', 'accessory', 'double', self::same(self::rx(3, [10, 12], null, null, 'Bajada de 3 s'))),
        ];

        $upperB = [
            self::item('Press banca', 'Pecho', 'main', 'percent', [
                1 => self::rx(3, 8, [68, 72], $mainRir[1]),
                2 => self::rx(3, 6, [72, 77], $mainRir[2]),
                3 => self::rx(3, 5, [70], $mainRir[3], 'Volumen · máxima velocidad'),
            ], ['note' => 'Volumen']),
            self::item('Jalón neutro', 'Espalda', 'accessory', 'double', self::same(self::rx(3, [8, 10], null, [1, 2]))),
            self::item('Remo seven', 'Espalda', 'accessory', 'double', self::same(self::rx(3, 10, null, [1, 2]))),
            self::item('Elevaciones laterales', 'Hombros', 'accessory', 'double', self::same(self::rx(4, [12, 15], null, [1, 2]))),
            self::item('Deltoide posterior', 'Hombros', 'accessory', 'double', self::same(self::rx(3, [12, 15], null, [1, 2]))),
            self::item('Curl de bíceps', 'Bíceps', 'accessory', 'double', self::same(self::rx(2, 12, null, [1, 2]))),
            self::item('Curl de antebrazo', 'Bíceps', 'accessory', 'double', self::same(self::rx(2, 15, null, [1, 2]))),
            $basket,
        ];

        $thursday = [
            self::item('Zona 2 en bici', null, 'cardio', 'none', [
                1 => ['duration_minutes' => 30], 2 => ['duration_minutes' => 40], 3 => ['duration_minutes' => 30],
            ], ['deload_rule' => 'keep']),
            self::item('Movilidad, tobillo y core', null, 'other', 'none', self::same([]), ['deload_rule' => 'keep']),
        ];

        $friday = [
            $basket,
            self::item('HIIT en bici', null, 'cardio', 'none', [
                1 => self::rx(2, 6), 2 => self::rx(3, 6), 3 => self::rx(2, 8),
            ], ['deload_rule' => 'drop', 'interval_spec' => '15 s / 15 s']),
        ];

        $lowerB = [
            $plyo('Saltos con carrera', [1 => self::rx(4, 3), 2 => self::rx(5, 3), 3 => self::rx(6, 2)]),
            $plyo('Salto a una pierna', [1 => self::rx(3, 3), 2 => self::rx(4, 3), 3 => self::rx(3, 3)], ['per_side' => true]),
            $plyo('Drop jump + salto largo', [2 => self::rx(3, 2), 3 => self::rx(3, 2)]),
            $plyo('Pogos', [1 => self::rx(2, 8), 2 => self::rx(2, 8), 3 => self::rx(1, 10)]),
            self::item('Lanzamiento de balón medicinal', 'Core', 'other', 'none', self::same(self::rx(3, 5)),
                ['note' => 'No cuenta como contacto']),
            $hangClean,
            self::item('Hip thrust', 'Glúteos', 'main', 'percent', [
                1 => self::rx(3, 8, [75, 80], $mainRir[1]),
                2 => self::rx(3, 6, [82, 87], $mainRir[2]),
                3 => self::rx(2, 5, [80], $mainRir[3], 'Explosivo'),
            ]),
            self::item('Belt squat', 'Piernas', 'main', 'fixed', [
                1 => self::rx(3, 6, null, [2]),
                2 => self::rx(3, 5, null, [2]),
                3 => self::rx(2, 5, null, [2], 'Rápido'),
            ], ['note' => 'O sentadilla búlgara']),
            self::item('Nórdico', 'Piernas', 'accessory', 'double', self::same(self::rx(3, [4, 6]))),
            self::item('Banda de tobillo (eversión e inversión)', 'Pantorrillas', 'accessory', 'double',
                self::same(self::rx(2, 15)), ['per_side' => true]),
            self::item('Pallof', 'Core', 'accessory', 'double', self::same(self::rx(3, 10)), ['per_side' => true]),
        ];

        return [
            'slug'             => self::SLUG,
            'name'             => 'Periodización híbrida anual — fuerza, potencia y salto',
            'description'      => 'Plan de 52 semanas: cuatro macrociclos de 12 semanas (acumulación, transformación y realización) '
                                . 'separados por una semana de transición. Combina fuerza, pliometría, básquet y cardio.',
            'rationale'        => self::rationale(),
            'weeks_per_macro'  => 12,
            'macro_count'      => 4,
            'transition_weeks' => 1,
            'blocks' => [
                ['position' => 1, 'name' => 'Acumulación', 'goal' => 'Volumen y base, cargas moderadas', 'weeks' => 4, 'deload_week' => 4,
                 'note' => 'Construye la base: más series y repeticiones con cargas moderadas para ganar tejido, técnica y capacidad de trabajo.'],
                ['position' => 2, 'name' => 'Transformación', 'goal' => 'Fuerza máxima: menos reps, más carga', 'weeks' => 4, 'deload_week' => 4,
                 'note' => 'Convierte esa base en fuerza máxima: menos repeticiones, más carga y RIR más bajo.'],
                ['position' => 3, 'name' => 'Realización', 'goal' => 'Potencia y salto: poco volumen, máxima velocidad', 'weeks' => 4, 'deload_week' => 4,
                 'note' => 'Expresa la fuerza como potencia: poco volumen, cargas altas movidas a máxima velocidad y saltos de calidad, nunca al fallo. Su última semana combina descarga y test.'],
            ],
            'days' => [
                ['weekday' => 1, 'name' => 'Upper A', 'kind' => 'strength', 'description' => 'Tren superior pesado + básquet (1 h)', 'items' => $upperA],
                ['weekday' => 2, 'name' => 'Lower A', 'kind' => 'strength', 'description' => 'Fuerza de piernas + pliometría', 'items' => $lowerA],
                ['weekday' => 3, 'name' => 'Upper B', 'kind' => 'strength', 'description' => 'Tren superior de volumen + básquet (1 h)', 'items' => $upperB],
                ['weekday' => 4, 'name' => 'Zona 2 + movilidad', 'kind' => 'activity', 'description' => 'Zona 2 en bici, movilidad, tobillo y core', 'items' => $thursday],
                ['weekday' => 5, 'name' => 'Básquet + HIIT', 'kind' => 'activity', 'description' => 'Básquet (1 h) y después HIIT en bici', 'items' => $friday],
                ['weekday' => 6, 'name' => 'Lower B', 'kind' => 'strength', 'description' => 'Potencia de piernas + pliometría', 'items' => $lowerB],
                ['weekday' => 7, 'name' => 'Descanso', 'kind' => 'rest', 'description' => 'Descanso', 'items' => []],
            ],
        ];
    }

    private static function rationale(): string
    {
        return <<<'MD'
**Periodización híbrida.** Este programa combina dos modelos. A gran escala sigue una periodización **por bloques** (Issurin): cada macrociclo de 12 semanas encadena tres bloques de 4 semanas —acumulación, transformación y realización— y cada uno concentra el estímulo en una cualidad para llevarla luego a la siguiente. Dentro de la semana aplica una **periodización ondulante diaria**: el mismo patrón se entrena con intensidades distintas (Upper A pesado y Upper B de volumen; Lower A de fuerza y Lower B de potencia), de modo que conviven el trabajo de fuerza y el de velocidad.

**Qué dice la evidencia.** El meta-análisis de Moesgaard et al. (2022, *Sports Medicine*), que comparó programas con el volumen igualado, encontró que periodizar produce algo más de fuerza máxima que no periodizar, con un efecto pequeño; en personas entrenadas el modelo ondulante tendió a superar al lineal, y no hubo diferencias en hipertrofia. La periodización no es magia: es una forma ordenada de sumar pequeñas ventajas.

**Fuerza + pliometría para el salto.** En básquet, combinar entrenamiento de fuerza con pliometría es lo que más mejora el salto vertical. Por eso cada día de pierna incluye saltos antes de la cargada, cuando el sistema nervioso está fresco.

**Cardio separado.** La zona 2 y el HIIT van en días distintos a los de pierna para no restarle potencia al salto.

**Descargas.** Cada cuarta semana baja el volumen un 40 % y vuelve a la intensidad de la primera semana del bloque: permite asimilar el trabajo y llegar fresco al bloque siguiente. La semana 12 combina descarga y test.
MD;
    }
}
