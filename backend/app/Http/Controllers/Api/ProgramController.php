<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProgramTemplate;
use App\Models\UserProgram;
use App\Services\Periodization\PlanCalendar;
use App\Services\Periodization\ProgramService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProgramController extends Controller
{
    public function __construct(private ProgramService $programs) {}

    private function todayDate(): CarbonImmutable
    {
        return ProgramService::localToday(request());
    }

    private function mine(Request $request): UserProgram
    {
        $p = $this->programs->current($request->user());
        abort_unless($p, 404, 'No tienes un plan activo.');
        return $p;
    }

    private function respond(UserProgram $p, int $status = 200)
    {
        return response()->json(['program' => $this->programs->present($p, $this->todayDate())], $status);
    }

    public function show(Request $request)
    {
        $p = $this->programs->current($request->user());
        return ['program' => $p ? $this->programs->present($p, $this->todayDate()) : null];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'template_id'           => 'required|exists:program_templates,id',
            'start_date'            => 'required|date_format:Y-m-d',
            'maxes'                 => 'nullable|array',
            'maxes.*.exercise_name' => 'required|string|max:150',
            'maxes.*.one_rm'        => 'required|numeric|min:1|max:1000',
        ]);
        $start = $this->mondayOrFail($data['start_date']);

        $p = $this->programs->activate(
            $request->user(), ProgramTemplate::findOrFail($data['template_id']),
            $start, $data['maxes'] ?? [], $this->todayDate(),
        );
        return $this->respond($p, 201);
    }

    /** Lunes de esta semana o posterior; si no, error de validación en start_date. */
    private function mondayOrFail(string $date): CarbonImmutable
    {
        $d = CarbonImmutable::parse($date);
        if (!$d->isMonday()) {
            throw ValidationException::withMessages(['start_date' => 'La fecha debe ser un lunes.']);
        }
        if ($d->lt(PlanCalendar::monday($this->todayDate()))) {
            throw ValidationException::withMessages(['start_date' => 'La fecha no puede ser de una semana pasada.']);
        }
        return $d;
    }

    public function today(Request $request)
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = isset($data['date']) ? CarbonImmutable::parse($data['date']) : $this->todayDate();
        return $this->programs->today($request->user(), $date);
    }

    public function week(Request $request, int $week)
    {
        return $this->programs->week($this->mine($request), $week, $this->todayDate());
    }

    public function pause(Request $request)
    {
        $p = $this->mine($request);
        $this->programs->pause($p, $this->todayDate());
        return $this->respond($p);
    }

    public function resume(Request $request)
    {
        $p = $this->mine($request);
        $this->programs->resume($p, $this->todayDate());
        return $this->respond($p);
    }

    public function skipBlock(Request $request)
    {
        $p = $this->mine($request);
        $this->programs->skipBlock($p, $this->todayDate());
        return $this->respond($p);
    }

    public function move(Request $request)
    {
        $data = $request->validate([
            'macro'      => 'required|integer|min:1',
            'start_date' => 'required|date_format:Y-m-d',
        ]);
        $p = $this->mine($request);
        $this->programs->moveMacro($p, (int) $data['macro'], $this->mondayOrFail($data['start_date']), $this->todayDate());
        return $this->respond($p);
    }

    public function restart(Request $request)
    {
        $new = $this->programs->restart($this->mine($request), $this->todayDate());
        return $this->respond($new);
    }

    public function destroy(Request $request)
    {
        $this->programs->deactivate($this->mine($request));
        return response()->noContent();
    }
}
