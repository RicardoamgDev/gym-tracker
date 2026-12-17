<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\ProgramTemplate;
use App\Models\User;
use Database\Seeders\HybridAnnualTemplate;
use Illuminate\Testing\TestResponse;

trait ProgramTestHelpers
{
    protected function templateId(): int
    {
        return ProgramTemplate::where('slug', HybridAnnualTemplate::SLUG)->value('id');
    }

    protected function defaultMaxes(): array
    {
        return [
            ['exercise_name' => 'Sentadilla', 'one_rm' => 145],
            ['exercise_name' => 'Press banca', 'one_rm' => 112],
            ['exercise_name' => 'Hang power clean', 'one_rm' => 85],
            ['exercise_name' => 'Peso muerto rumano', 'one_rm' => 125],
            ['exercise_name' => 'Hip thrust', 'one_rm' => 135],
        ];
    }

    protected function activate(User $user, string $start = '2027-01-04', ?array $maxes = null): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/program', [
            'template_id' => $this->templateId(),
            'start_date'  => $start,
            'maxes'       => $maxes ?? $this->defaultMaxes(),
        ]);
    }

    protected function exerciseId(User $user, string $name): int
    {
        return Exercise::where('user_id', $user->id)->where('name', $name)->value('id');
    }
}
