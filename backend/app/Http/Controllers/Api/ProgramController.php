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

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    private function mine(Request $request): UserProgram
    {
        $p = $this->programs->current($request->user());
        abort_unless($p, 404, 'No tienes un plan activo.');
        return $p;
    }

    private function respond(UserProgram $p, int $status = 200)
    {
        return response()->json(['program' => $this->programs->present($p, $this->today())], $status);
    }

    public function show(Request $request)
    {
        $p = $this->programs->current($request->user());
        return ['program' => $p ? $this->programs->present($p, $this->today()) : null];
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
            $start, $data['maxes'] ?? [], $this->today(),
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
        if ($d->lt(PlanCalendar::monday($this->today()))) {
            throw ValidationException::withMessages(['start_date' => 'La fecha no puede ser de una semana pasada.']);
        }
        return $d;
    }
}
