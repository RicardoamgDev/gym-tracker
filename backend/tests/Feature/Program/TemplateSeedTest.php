<?php

namespace Tests\Feature\Program;

use App\Models\ProgramTemplate;
use App\Models\TemplateItem;
use App\Models\User;
use Database\Seeders\HybridAnnualTemplate;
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

    private function contacts(string $day, int $block): int
    {
        $tpl = ProgramTemplate::where('slug', HybridAnnualTemplate::SLUG)->firstOrFail();
        $blockId = $tpl->blocks()->where('position', $block)->value('id');
        $dayId = $tpl->days()->where('name', $day)->value('id');

        return TemplateItem::where('template_day_id', $dayId)->where('template_block_id', $blockId)
            ->where('role', 'plyo')->get()
            ->sum(fn ($i) => $i->sets * $i->reps_max * ($i->contacts_per_rep ?? 1) * ($i->per_side ? 2 : 1));
    }

    public function test_la_plantilla_anual_queda_cargada(): void
    {
        $tpl = ProgramTemplate::where('slug', HybridAnnualTemplate::SLUG)->firstOrFail();

        $this->assertSame([12, 4, 1], [$tpl->weeks_per_macro, $tpl->macro_count, $tpl->transition_weeks]);
        $this->assertSame(['Acumulación', 'Transformación', 'Realización'], $tpl->blocks->pluck('name')->all());
        $this->assertSame(['strength', 'strength', 'strength', 'activity', 'activity', 'strength', 'rest'],
            $tpl->days->pluck('kind')->all());
        $this->assertStringContainsString('Moesgaard', $tpl->rationale);
    }

    public function test_los_contactos_de_salto_cuadran_con_la_tabla(): void
    {
        $this->assertSame([39, 57, 30], [$this->contacts('Lower A', 1), $this->contacts('Lower A', 2), $this->contacts('Lower A', 3)]);
        $this->assertSame([46, 61, 46], [$this->contacts('Lower B', 1), $this->contacts('Lower B', 2), $this->contacts('Lower B', 3)]);
    }

    public function test_install_es_idempotente(): void
    {
        $before = TemplateItem::count();
        HybridAnnualTemplate::install();

        $this->assertSame(1, ProgramTemplate::where('slug', HybridAnnualTemplate::SLUG)->count());
        $this->assertSame($before, TemplateItem::count());
    }
}
