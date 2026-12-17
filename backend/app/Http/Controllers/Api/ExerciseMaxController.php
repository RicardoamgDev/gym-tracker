<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExerciseMax;
use App\Models\ProgramTemplate;
use App\Services\Periodization\ProgramService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExerciseMaxController extends Controller
{
    public function __construct(private ProgramService $programs) {}

    /**
     * Con template_id: una fila por ejercicio de la plantilla que va por % del
     * 1RM, con el último 1RM registrado y el estimado Epley (para activar).
     * Sin template_id: el último 1RM de cada ejercicio del usuario.
     */
    public function index(Request $request)
    {
        $data = $request->validate(['template_id' => 'nullable|exists:program_templates,id']);
        $user = $request->user();
        $latest = fn (int $exId) => ExerciseMax::where('user_id', $user->id)->where('exercise_id', $exId)
            ->orderByDesc('measured_on')->orderByDesc('id')->first();

        if (!empty($data['template_id'])) {
            $tpl = ProgramTemplate::findOrFail($data['template_id']);
            $map = $this->programs->exerciseMap($user);
            return collect($this->programs->percentExerciseNames($tpl))->map(function ($name) use ($map, $latest, $user) {
                $exId = $map[ProgramService::norm($name)] ?? null;
                $max = $exId ? $latest($exId) : null;
                return [
                    'exercise_name' => $name,
                    'exercise_id'   => $exId,
                    'one_rm'        => $max?->one_rm,
                    'measured_on'   => $max?->measured_on?->format('Y-m-d'),
                    'source'        => $max?->source,
                    'epley'         => $exId ? $this->programs->epley($user, $exId) : null,
                ];
            })->values();
        }

        return ExerciseMax::where('user_id', $user->id)->with('exercise:id,name')
            ->orderByDesc('measured_on')->orderByDesc('id')->get()
            ->unique('exercise_id')->values();
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'exercise_id' => ['required', Rule::exists('exercises', 'id')->where('user_id', $user->id)],
            'one_rm'      => 'required|numeric|min:1|max:1000',
            'measured_on' => 'nullable|date_format:Y-m-d',
        ]);

        $max = ExerciseMax::create([
            'user_id'     => $user->id,
            'exercise_id' => $data['exercise_id'],
            'one_rm'      => $data['one_rm'],
            'source'      => 'manual',
            'measured_on' => $data['measured_on'] ?? ProgramService::localToday($request)->format('Y-m-d'),
        ]);
        return response()->json($max, 201);
    }
}
