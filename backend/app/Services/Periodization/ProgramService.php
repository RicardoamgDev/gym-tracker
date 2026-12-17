<?php
namespace App\Services\Periodization;

use App\Models\Exercise;
use App\Models\ExerciseMax;
use App\Models\MuscleGroup;
use App\Models\ProgramTemplate;
use App\Models\TemplateDay;
use App\Models\TemplateItem;
use App\Models\User;
use App\Models\UserProgram;
use App\Models\Workout;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Une la base de datos con la lógica pura (PlanCalendar, PlanPosition, Prescriber).
 * Las reglas de negocio que fallan responden con abort(): 409 conflicto, 422 inválido.
 */
class ProgramService
{
    /** Nombre comparable: sin mayúsculas ni acentos (como la collation de MySQL). */
    public static function norm(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }

    public function current(User $user): ?UserProgram
    {
        return UserProgram::where('user_id', $user->id)
            ->whereIn('status', ['active', 'paused'])
            ->latest('id')
            ->first();
    }

    public function shape(ProgramTemplate $t): array
    {
        return [
            'weeks_per_macro'  => $t->weeks_per_macro,
            'macro_count'      => $t->macro_count,
            'transition_weeks' => $t->transition_weeks,
            'blocks'           => $t->blocks->map(fn ($b) => [
                'position' => $b->position, 'weeks' => $b->weeks, 'deload_week' => $b->deload_week,
            ])->values()->all(),
        ];
    }

    public function calendar(UserProgram $p): PlanCalendar
    {
        $adjustments = $p->adjustments()->get()->map(fn ($a) => [
            'type'           => $a->type,
            'plan_week'      => $a->plan_week,
            'effective_date' => $a->effective_date->format('Y-m-d'),
            'shift_weeks'    => $a->shift_weeks,
            'meta'           => $a->meta,
        ])->all();

        return new PlanCalendar(
            CarbonImmutable::parse($p->start_date->format('Y-m-d')),
            $adjustments,
            PlanPosition::totalWeeks($this->shape($p->template)),
        );
    }

    /** @return array{status:string,position:?array} */
    public function state(UserProgram $p, CarbonImmutable $date): array
    {
        $at = $this->calendar($p)->weekAt($date);
        return [
            'status'   => $at['status'],
            'position' => $at['plan_week'] ? PlanPosition::at($at['plan_week'], $this->shape($p->template)) : null,
        ];
    }

    public function present(UserProgram $p, CarbonImmutable $today): array
    {
        $p->refresh();
        $tpl = $p->template;
        return [
            'id'          => $p->id,
            'status'      => $p->status,
            'start_date'  => $p->start_date->format('Y-m-d'),
            'paused_at'   => $p->paused_at?->format('Y-m-d'),
            'total_weeks' => PlanPosition::totalWeeks($this->shape($tpl)),
            'template'    => [
                'id' => $tpl->id, 'slug' => $tpl->slug, 'name' => $tpl->name,
                'macro_count' => $tpl->macro_count, 'weeks_per_macro' => $tpl->weeks_per_macro,
                'blocks' => $tpl->blocks->map(fn ($b) => $b->only(['position', 'name', 'goal']))->values(),
            ],
            'state' => $this->state($p, $today),
        ];
    }

    public function activate(User $user, ProgramTemplate $tpl, CarbonImmutable $start, array $maxes, CarbonImmutable $today): UserProgram
    {
        return DB::transaction(function () use ($user, $tpl, $start, $maxes, $today) {
            // Serializa activaciones simultáneas del mismo usuario.
            User::whereKey($user->id)->lockForUpdate()->first();
            abort_if($this->current($user) !== null, 409, 'Ya tienes un plan activo o en pausa.');

            $program = UserProgram::create([
                'user_id'             => $user->id,
                'program_template_id' => $tpl->id,
                'start_date'          => $start->format('Y-m-d'),
                'status'              => 'active',
            ]);

            $ids = $this->ensureExercises($user, $tpl);
            // Si el plan empezó este lunes, el 1RM inicial vale desde ese lunes.
            $measuredOn = $start->lt($today) ? $start : $today;
            foreach ($maxes as $m) {
                $exId = $ids[self::norm($m['exercise_name'])] ?? null;
                if (!$exId) {
                    continue;
                }
                ExerciseMax::create([
                    'user_id'         => $user->id,
                    'exercise_id'     => $exId,
                    'one_rm'          => $m['one_rm'],
                    'source'          => 'initial',
                    'measured_on'     => $measuredOn->format('Y-m-d'),
                    'user_program_id' => $program->id,
                ]);
            }
            return $program;
        });
    }

    /** nombre normalizado => id de los ejercicios del usuario */
    public function exerciseMap(User $user): array
    {
        return Exercise::where('user_id', $user->id)->get(['id', 'name'])
            ->mapWithKeys(fn ($e) => [self::norm($e->name) => $e->id])
            ->all();
    }

    /** Ítems que se registran como series: días de fuerza, con series y que no son cardio. */
    public function exerciseItems(ProgramTemplate $tpl)
    {
        return TemplateItem::whereHas('day', fn ($q) => $q->where('program_template_id', $tpl->id)->where('kind', 'strength'))
            ->whereNotNull('sets')
            ->where('role', '!=', 'cardio')
            ->orderBy('id')
            ->get()
            ->unique(fn ($i) => self::norm($i->exercise_name));
    }

    /** Crea en el catálogo del usuario los ejercicios de la plantilla que le falten. */
    public function ensureExercises(User $user, ProgramTemplate $tpl): array
    {
        $map = $this->exerciseMap($user);
        foreach ($this->exerciseItems($tpl) as $item) {
            $key = self::norm($item->exercise_name);
            if (isset($map[$key])) {
                continue;
            }
            $group = MuscleGroup::firstOrCreate(['name' => $item->muscle_group ?? 'Core', 'user_id' => null]);
            try {
                $ex = Exercise::create([
                    'user_id' => $user->id, 'muscle_group_id' => $group->id,
                    'name' => $item->exercise_name, 'unit' => 'kg',
                ]);
            } catch (UniqueConstraintViolationException) {
                $ex = Exercise::where('user_id', $user->id)->where('name', $item->exercise_name)->first();
            }
            if ($ex) {
                $map[$key] = $ex->id;
            }
        }
        return $map;
    }

    /** Ejercicios cuya carga va por % del 1RM (los que se piden al activar). */
    public function percentExerciseNames(ProgramTemplate $tpl): array
    {
        return TemplateItem::whereHas('day', fn ($q) => $q->where('program_template_id', $tpl->id))
            ->where('progression', 'percent')
            ->orderBy('id')
            ->pluck('exercise_name')
            ->unique()
            ->values()
            ->all();
    }

    /** Mejor 1RM estimado (Epley) del historial, hasta una fecha. */
    public function epley(User $user, int $exerciseId, ?CarbonImmutable $until = null): ?float
    {
        $v = DB::table('workout_sets as ws')
            ->join('workouts as w', 'w.id', '=', 'ws.workout_id')
            ->where('w.user_id', $user->id)
            ->where('ws.exercise_id', $exerciseId)
            ->when($until, fn ($q) => $q->whereDate('w.date', '<=', $until->format('Y-m-d')))
            ->max(DB::raw('ws.weight * (1 + ws.reps / 30.0)'));
        return $v ? round((float) $v, 1) : null;
    }

    /** 1RM vigente a una fecha; si no hay registro, el estimado por Epley. */
    public function oneRmFor(User $user, int $exerciseId, CarbonImmutable $asOf): ?float
    {
        $max = ExerciseMax::where('user_id', $user->id)
            ->where('exercise_id', $exerciseId)
            ->whereDate('measured_on', '<=', $asOf->format('Y-m-d'))
            ->orderByDesc('measured_on')->orderByDesc('id')
            ->value('one_rm');
        return $max !== null ? (float) $max : $this->epley($user, $exerciseId, $asOf);
    }
    /** @var array<string, ?CarbonImmutable> lunes de inicio de cada macro, por plan */
    private array $macroStarts = [];

    private function macroStart(UserProgram $p, int $macro): ?CarbonImmutable
    {
        $key = $p->id . ':' . $macro;
        if (!array_key_exists($key, $this->macroStarts)) {
            $first = PlanPosition::firstWeekOfMacro($macro, $this->shape($p->template));
            $this->macroStarts[$key] = $this->calendar($p)->mondayOfWeek($first);
        }
        return $this->macroStarts[$key];
    }

    /** Series de la última sesión con ese ejercicio hasta la fecha (para double y fixed). */
    public function lastSets(User $user, int $exerciseId, CarbonImmutable $asOf, ?int $excludeWorkout = null): ?array
    {
        $w = $user->workouts()
            ->whereHas('sets', fn ($q) => $q->where('exercise_id', $exerciseId))
            ->whereDate('date', '<=', $asOf->format('Y-m-d'))
            ->when($excludeWorkout, fn ($q) => $q->where('id', '!=', $excludeWorkout))
            ->orderByDesc('date')->orderByDesc('id')
            ->with(['sets' => fn ($q) => $q->where('exercise_id', $exerciseId)])
            ->first();

        return $w?->sets->map(fn ($s) => [
            'weight' => (float) $s->weight, 'reps' => (int) $s->reps, 'rir' => $s->rir,
        ])->all();
    }

    public function dayArray(TemplateDay $day): array
    {
        return $day->only(['id', 'weekday', 'name', 'kind', 'description']);
    }

    /** Prescripción de un día en una posición; [] en descanso o transición. */
    public function prescribeDay(UserProgram $p, array $pos, TemplateDay $day, CarbonImmutable $date, ?int $excludeWorkout = null): array
    {
        if ($pos['is_transition'] || $day->kind === 'rest') {
            return [];
        }
        $user = $p->user;
        $block = $p->template->blocks->firstWhere('position', $pos['block']);
        $map = $this->exerciseMap($user);
        // El % se calcula con el 1RM vigente al inicio del macrociclo.
        $asOf = $this->macroStart($p, $pos['macro']) ?? $date;

        $out = [];
        foreach ($day->items->where('template_block_id', $block->id)->sortBy('position') as $item) {
            $exId = $map[self::norm($item->exercise_name)] ?? null;
            $oneRm = ($item->progression === 'percent' && $exId) ? $this->oneRmFor($user, $exId, $asOf) : null;
            $last = (in_array($item->progression, ['double', 'fixed'], true) && $exId)
                ? $this->lastSets($user, $exId, $date, $excludeWorkout) : null;

            $rx = Prescriber::prescribe($item->toArray(), $pos, $oneRm, $last);
            if ($rx !== null) {
                $out[] = $rx + ['exercise_id' => $exId, 'one_rm' => $oneRm];
            }
        }
        return $out;
    }

    public function linkedWorkoutId(UserProgram $p, int $week, int $dayId): ?int
    {
        return Workout::where('user_program_id', $p->id)->where('program_week', $week)
            ->where('template_day_id', $dayId)->orderByDesc('id')->value('id');
    }

    /** Sesión sugerida para una fecha. status: off | not_started | paused | finished | transition | rest | session */
    public function today(User $user, CarbonImmutable $date): array
    {
        $p = $this->current($user);
        if (!$p) {
            return ['status' => 'off'];
        }
        $state = $this->state($p, $date);
        $base = [
            'status' => $state['status'], 'program_id' => $p->id, 'date' => $date->format('Y-m-d'),
            'start_date' => $p->start_date->format('Y-m-d'), 'position' => $state['position'],
        ];
        if ($state['status'] !== 'active') {
            return $base;
        }
        $pos = $state['position'];
        if ($pos['is_transition']) {
            return array_merge($base, ['status' => 'transition']);
        }
        $day = $p->template->days->firstWhere('weekday', $date->dayOfWeekIso);
        if (!$day || $day->kind === 'rest') {
            return array_merge($base, ['status' => 'rest', 'day' => $day ? $this->dayArray($day) : null]);
        }
        return array_merge($base, [
            'status'     => 'session',
            'day'        => $this->dayArray($day),
            'items'      => $this->prescribeDay($p, $pos, $day, $date),
            'workout_id' => $this->linkedWorkoutId($p, $pos['plan_week'], $day->id),
        ]);
    }

    public function week(UserProgram $p, int $planWeek, CarbonImmutable $today): array
    {
        $shape = $this->shape($p->template);
        abort_unless($planWeek >= 1 && $planWeek <= PlanPosition::totalWeeks($shape), 404, 'Semana fuera del plan.');
        $pos = PlanPosition::at($planWeek, $shape);
        $monday = $this->calendar($p)->mondayOfWeek($planWeek);

        $days = $p->template->days->map(function (TemplateDay $day) use ($p, $pos, $planWeek, $monday, $today) {
            $date = $monday?->addDays($day->weekday - 1);
            return [
                'day'        => $this->dayArray($day),
                'date'       => $date?->format('Y-m-d'),
                'items'      => $this->prescribeDay($p, $pos, $day, $date ?? $today),
                'workout_id' => $this->linkedWorkoutId($p, $planWeek, $day->id),
            ];
        })->values();

        return ['plan_week' => $planWeek, 'position' => $pos, 'monday' => $monday?->format('Y-m-d'), 'days' => $days];
    }

    /** template_item_id => objetivos, para guardar la copia en workout_sets. */
    public function targetsFor(UserProgram $p, int $planWeek, TemplateDay $day, CarbonImmutable $date, ?int $excludeWorkout = null): array
    {
        $pos = PlanPosition::at($planWeek, $this->shape($p->template));
        return collect($this->prescribeDay($p, $pos, $day, $date, $excludeWorkout))
            ->mapWithKeys(fn ($rx) => [$rx['template_item_id'] => [
                'target_reps'   => $rx['reps_max'],
                'target_weight' => $rx['target_weight'],
                'target_rir'    => $rx['rir_min'],
                'target_pct'    => $rx['target_pct'],
            ]])->all();
    }
}
