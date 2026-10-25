<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\WorkoutSet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExerciseController extends Controller
{
    public function index(Request $request)
    {
        // Solo los ejercicios del usuario. La plantilla global (user_id = null)
        // no se expone: se copia a cada usuario al registrarse.
        // withCount('sets') permite al frontend mostrar solo los ejercicios
        // que ya tienen registros (p. ej. en Progresión).
        return Exercise::query()
            ->where('user_id', $request->user()->id)
            ->with('muscleGroup')
            ->withCount('sets')
            ->orderBy('name')
            ->get();
    }

    public function store(Request $request)
    {
        $userId = $request->user()->id;
        $data = $request->validate([
            'muscle_group_id' => ['required',
                Rule::exists('muscle_groups', 'id')->where(fn ($q) => MuscleGroup::visibleTo($q, $userId))],
            'name'            => 'required|string|max:150',
            'unit'            => 'nullable|in:kg,lb',
        ]);
        $data['name'] = trim($data['name']);

        // Idempotente por nombre: un doble toque (o un reintento) devuelve el
        // mismo ejercicio en vez de crear un duplicado. El índice único
        // (user_id, name) cubre la carrera entre dos peticiones simultáneas.
        $existing = $request->user()->exercises()->where('name', $data['name'])->first();
        if ($existing) {
            return $existing->load('muscleGroup');
        }
        try {
            $exercise = $request->user()->exercises()->create($data);
        } catch (UniqueConstraintViolationException) {
            $exercise = $request->user()->exercises()->where('name', $data['name'])->firstOrFail();
        }
        return $exercise->load('muscleGroup');
    }

    /**
     * Historial de un ejercicio para la pantalla de sesión:
     *   sessions    últimas N sesiones donde aparece, solo con sus series
     *   best_weight serie más pesada de siempre (a igual peso, más reps)
     *   best_e1rm   mejor 1RM estimado (Epley: peso × (1 + reps / 30))
     * exclude omite una sesión (la que se está editando), para que no se
     * compare consigo misma.
     */
    public function history(Request $request, Exercise $exercise)
    {
        $userId = $request->user()->id;
        abort_unless($exercise->user_id === $userId, 403);
        $data = $request->validate([
            'limit'   => 'nullable|integer|min:1|max:20',
            'exclude' => 'nullable|integer',
        ]);
        $exclude = $data['exclude'] ?? null;

        $sessions = $request->user()->workouts()
            ->whereHas('sets', fn ($q) => $q->where('exercise_id', $exercise->id))
            ->when($exclude, fn ($q) => $q->where('id', '!=', $exclude))
            ->with(['sets' => fn ($q) => $q->where('exercise_id', $exercise->id)->orderBy('set_number')])
            ->orderByDesc('date')->orderByDesc('started_at')->orderByDesc('id')
            ->limit($data['limit'] ?? 6)
            ->get()
            ->map(fn ($w) => [
                'id'         => $w->id,
                'name'       => $w->name,
                'date'       => $w->date->format('Y-m-d'),
                'started_at' => $w->started_at,
                'sets'       => $w->sets->map(fn ($s) => [
                    'weight' => (float) $s->weight,
                    'reps'   => (int) $s->reps,
                    'rpe'    => $s->rpe,
                ])->values(),
            ]);

        $all = WorkoutSet::query()
            ->join('workouts as w', 'w.id', '=', 'workout_sets.workout_id')
            ->where('w.user_id', $userId)
            ->where('workout_sets.exercise_id', $exercise->id)
            ->when($exclude, fn ($q) => $q->where('w.id', '!=', $exclude))
            ->get(['workout_sets.weight', 'workout_sets.reps', 'w.date']);

        $bestWeight = null;
        $bestE1rm = null;
        foreach ($all as $s) {
            $weight = (float) $s->weight;
            $reps = (int) $s->reps;
            $date = substr((string) $s->date, 0, 10);
            if (!$bestWeight || $weight > $bestWeight['weight']
                || ($weight === $bestWeight['weight'] && $reps > $bestWeight['reps'])) {
                $bestWeight = ['weight' => $weight, 'reps' => $reps, 'date' => $date];
            }
            $e1rm = round($weight * (1 + $reps / 30), 1);
            if (!$bestE1rm || $e1rm > $bestE1rm['value']) {
                $bestE1rm = ['value' => $e1rm, 'weight' => $weight, 'reps' => $reps, 'date' => $date];
            }
        }

        return [
            'sessions'    => $sessions,
            'best_weight' => $bestWeight,
            'best_e1rm'   => $bestE1rm,
        ];
    }

    public function destroy(Request $request, Exercise $exercise)
    {
        // Red de seguridad: la plantilla global no es borrable por nadie.
        abort_if($exercise->user_id === null, 403, 'Ejercicio de plantilla, no borrable.');
        abort_unless($exercise->user_id === $request->user()->id, 403);
        $exercise->delete();
        return response()->noContent();
    }
}
