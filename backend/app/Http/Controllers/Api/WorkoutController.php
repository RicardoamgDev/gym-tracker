<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TemplateDay;
use App\Models\UserProgram;
use App\Models\Workout;
use App\Services\Periodization\PlanPosition;
use App\Services\Periodization\ProgramService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkoutController extends Controller
{
    public function __construct(private ProgramService $programs) {}

    /**
     * Paginado: el historial crece sin límite y no se debe mandar entero.
     *   from    solo sesiones desde esa fecha (incluida), p. ej. la semana actual
     *   before  solo sesiones anteriores a esa fecha, p. ej. el historial pasado
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'from'     => 'nullable|date',
            'before'   => 'nullable|date',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return $request->user()->workouts()
            ->with('sets.exercise.muscleGroup')
            ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('date', '>=', $d))
            ->when($data['before'] ?? null, fn ($q, $d) => $q->whereDate('date', '<', $d))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate($data['per_page'] ?? 20);
    }

    public function show(Request $request, Workout $workout)
    {
        $this->authorizeOwner($request, $workout);
        return $workout->load('sets.exercise.muscleGroup');
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request, null);
        $link = $this->resolveLink($request, $data, null);

        $workout = DB::transaction(function () use ($request, $data, $link) {
            $workout = $request->user()->workouts()->create($this->attributes($data, $link, null));
            $this->syncSets($workout, $link['sets'] ?? $data['sets'] ?? [], $link);
            return $workout;
        });

        return $workout->load('sets.exercise.muscleGroup');
    }

    public function update(Request $request, Workout $workout)
    {
        $this->authorizeOwner($request, $workout);
        $data = $this->validateData($request, $workout);
        $link = $this->resolveLink($request, $data, $workout);

        DB::transaction(function () use ($workout, $data, $link) {
            $workout->update($this->attributes($data, $link, $workout));
            $workout->sets()->delete();
            $this->syncSets($workout, $link['sets'] ?? $data['sets'] ?? [], $link);
        });

        return $workout->load('sets.exercise.muscleGroup');
    }

    public function destroy(Request $request, Workout $workout)
    {
        $this->authorizeOwner($request, $workout);
        $workout->delete();
        return response()->noContent();
    }

    private function authorizeOwner(Request $request, Workout $workout): void
    {
        abort_unless($workout->user_id === $request->user()->id, 403);
    }

    private function validateData(Request $request, ?Workout $existing): array
    {
        // Las sesiones de actividad (básquet, zona 2...) no llevan series pero sí duración.
        $isActivity = $request->input('type', $existing?->type) === 'activity';

        return $request->validate([
            'type'                  => 'nullable|in:strength,activity',
            'name'                  => 'nullable|string|max:120',
            'date'                  => 'required|date',
            'started_at'            => 'nullable|date',
            'ended_at'              => 'nullable|date|after_or_equal:started_at',
            'duration_minutes'      => ['nullable', Rule::requiredIf($isActivity), 'integer', 'min:0', 'max:1440'],
            'notes'                 => 'nullable|string',
            'user_program_id'       => ['nullable',
                Rule::exists('user_programs', 'id')->where('user_id', $request->user()->id)],
            'program_week'          => 'nullable|integer|min:1',
            'template_day_id'       => 'nullable|integer',
            'sets'                  => $isActivity ? 'nullable|array' : 'required|array|min:1',
            // Solo ejercicios propios: nunca los de otro usuario ni la plantilla global.
            'sets.*.exercise_id'    => ['required',
                Rule::exists('exercises', 'id')->where('user_id', $request->user()->id)],
            'sets.*.set_number'     => 'nullable|integer|min:1',
            'sets.*.reps'           => 'required|integer|min:1',
            'sets.*.weight'         => 'nullable|numeric|min:0',
            'sets.*.rir'            => 'nullable|integer|min:0|max:10',
            'sets.*.template_item_id' => 'nullable|integer',
        ]);
    }

    /**
     * Vínculo con el plan. Si el pedido no trae user_program_id, al editar se
     * conserva el que ya tenía la sesión. Devuelve también los objetivos de
     * cada ítem, que calcula el servidor (lo que mande el cliente se ignora).
     *
     * @return array{program_id:?int,week:?int,day_id:?int,targets:array,exerciseOf:array,sets:array}|null
     */
    private function resolveLink(Request $request, array $data, ?Workout $existing): ?array
    {
        $hasKey = array_key_exists('user_program_id', $data);
        $programId = $hasKey ? $data['user_program_id'] : $existing?->user_program_id;
        if (!$programId) {
            // Plan desactivado: sin user_program_id en el pedido se conservan los datos del plan.
            return (!$hasKey && $existing) ? $this->orphanLink($data, $existing) : null;
        }
        $week = $hasKey ? ($data['program_week'] ?? null) : $existing->program_week;
        $dayId = $hasKey ? ($data['template_day_id'] ?? null) : $existing->template_day_id;

        $program = UserProgram::where('user_id', $request->user()->id)->find($programId);
        $day = $program ? TemplateDay::where('program_template_id', $program->program_template_id)->find($dayId) : null;
        // Vincular (user_program_id explícito y distinto del actual) solo a un plan vigente.
        if ($program && $hasKey && (int) $existing?->user_program_id !== $program->id
            && !in_array($program->status, ['active', 'paused'], true)) {
            throw ValidationException::withMessages(['user_program_id' => 'El plan ya no está vigente.']);
        }
        $total = $program ? PlanPosition::totalWeeks($this->programs->shape($program->template)) : 0;
        if (!$program || !$day || !$week || $week > $total) {
            throw ValidationException::withMessages(['user_program_id' => 'El vínculo con el plan no es válido.']);
        }

        $targets = $this->programs->targetsFor($program, (int) $week, $day, CarbonImmutable::parse($data['date']), $existing?->id);
        $exerciseOf = array_map(fn ($t) => $t['exercise_id'], $targets);
        $targets = array_map(fn ($t) => Arr::except($t, 'exercise_id'), $targets);

        // Al editar el mismo día del mismo plan se conserva la copia de objetivos ya guardada.
        $sameSlot = $existing && (int) $existing->user_program_id === $program->id
            && (int) $existing->program_week === (int) $week && (int) $existing->template_day_id === $day->id;
        $old = $sameSlot ? $existing->sets()->get() : collect();
        foreach ($old->whereNotNull('template_item_id')->unique('template_item_id') as $o) {
            $targets[$o->template_item_id] = [
                'target_reps' => $o->target_reps, 'target_reps_min' => $o->target_reps_min,
                'target_weight' => $o->target_weight,
                'target_rir' => $o->target_rir, 'target_pct' => $o->target_pct,
            ];
        }

        $sets = [];
        foreach ($data['sets'] ?? [] as $i => $set) {
            $itemId = $set['template_item_id'] ?? null;
            if (!$itemId) {
                $prev = $old->first(fn ($o) => $o->template_item_id
                    && (int) $o->exercise_id === (int) $set['exercise_id']
                    && (int) $o->set_number === (int) ($set['set_number'] ?? $i + 1));
                $itemId = $prev?->template_item_id;
                $set['template_item_id'] = $itemId;
            }
            if ($itemId && !array_key_exists($itemId, $targets)) {
                throw ValidationException::withMessages(['sets' => 'Hay ejercicios que no son de esta sesión del plan.']);
            }
            $sets[] = $set;
        }
        return ['program_id' => $program->id, 'week' => (int) $week, 'day_id' => $day->id,
            'targets' => $targets, 'exerciseOf' => $exerciseOf, 'sets' => $sets];
    }

    /**
     * Sesión cuyo plan se desactivó: conserva semana, día y objetivos guardados
     * (por ejercicio y número de serie), sin vínculo con ningún plan.
     */
    private function orphanLink(array $data, Workout $existing): ?array
    {
        $old = $existing->sets()->whereNotNull('template_item_id')->get();
        if (!$existing->program_week && $old->isEmpty()) {
            return null;
        }
        $targets = [];
        $exerciseOf = [];
        foreach ($old->unique('template_item_id') as $o) {
            $targets[$o->template_item_id] = [
                'target_reps' => $o->target_reps, 'target_reps_min' => $o->target_reps_min,
                'target_weight' => $o->target_weight,
                'target_rir' => $o->target_rir, 'target_pct' => $o->target_pct,
            ];
            $exerciseOf[$o->template_item_id] = $o->exercise_id;
        }
        $sets = [];
        foreach ($data['sets'] ?? [] as $i => $set) {
            $prev = $old->first(fn ($o) => (int) $o->exercise_id === (int) $set['exercise_id']
                && (int) $o->set_number === (int) ($set['set_number'] ?? $i + 1));
            $set['template_item_id'] = $prev?->template_item_id;
            $sets[] = $set;
        }
        return ['program_id' => null, 'week' => $existing->program_week, 'day_id' => $existing->template_day_id,
            'targets' => $targets, 'exerciseOf' => $exerciseOf, 'sets' => $sets];
    }

    private function attributes(array $data, ?array $link, ?Workout $existing): array
    {
        return [
            'type'             => $data['type'] ?? ($existing?->type ?? 'strength'),
            'name'             => $data['name'] ?? null,
            'date'             => $data['date'],
            'started_at'       => $data['started_at'] ?? null,
            'ended_at'         => $data['ended_at'] ?? null,
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'notes'            => $data['notes'] ?? null,
            'user_program_id'  => $link['program_id'] ?? null,
            'program_week'     => $link['week'] ?? null,
            'template_day_id'  => $link['day_id'] ?? null,
        ];
    }

    private function syncSets(Workout $workout, array $sets, ?array $link): void
    {
        foreach ($sets as $i => $set) {
            $itemId = $set['template_item_id'] ?? null;
            $target = ($link && $itemId) ? ($link['targets'][$itemId] ?? null) : null;
            // El peso objetivo es del ejercicio del plan: con otro ejercicio no aplica.
            if ($target && (int) ($link['exerciseOf'][$itemId] ?? $set['exercise_id']) !== (int) $set['exercise_id']) {
                $target['target_weight'] = null;
            }
            $workout->sets()->create(array_merge([
                'exercise_id'      => $set['exercise_id'],
                'set_number'       => $set['set_number'] ?? ($i + 1),
                'reps'             => $set['reps'],
                'weight'           => $set['weight'] ?? 0,
                'rir'              => $set['rir'] ?? null,
                'template_item_id' => $target ? $itemId : null,
            ], $target ?? []));
        }
    }
}
