<?php

namespace Tests\Feature\Program;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TemplateSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_existen_las_tablas_y_columnas_nuevas(): void
    {
        foreach (['program_templates', 'template_blocks', 'template_days', 'template_items',
                  'user_programs', 'program_adjustments', 'exercise_maxes'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Falta la tabla $table");
        }
        $this->assertTrue(Schema::hasColumns('workouts', ['type', 'user_program_id', 'program_week', 'template_day_id']));
        $this->assertTrue(Schema::hasColumns('workout_sets', [
            'rir', 'template_item_id', 'target_reps', 'target_weight', 'target_rir', 'target_pct',
        ]));
    }

    public function test_una_sesion_creada_como_hoy_queda_de_fuerza_y_sin_vinculo(): void
    {
        $user = User::factory()->create();
        $w = $user->workouts()->create(['date' => '2027-01-04'])->fresh();

        $this->assertSame('strength', $w->type);
        $this->assertNull($w->user_program_id);
    }
}
