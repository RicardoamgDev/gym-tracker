<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProgramTemplate;
use App\Services\Periodization\PlanPosition;
use App\Services\Periodization\ProgramService;

class ProgramTemplateController extends Controller
{
    public function __construct(private ProgramService $programs) {}

    public function index()
    {
        return ProgramTemplate::query()
            ->select(['id', 'slug', 'name', 'description', 'weeks_per_macro', 'macro_count', 'transition_weeks'])
            ->withCount(['days as training_days_count' => fn ($q) => $q->where('kind', '!=', 'rest')])
            ->orderBy('name')
            ->get()
            ->map(fn ($t) => $t->toArray() + ['total_weeks' => PlanPosition::totalWeeks($this->programs->shape($t))]);
    }

    public function show(ProgramTemplate $template)
    {
        $template->load(['blocks', 'days.items']);
        return $template->toArray() + ['total_weeks' => PlanPosition::totalWeeks($this->programs->shape($template))];
    }
}
