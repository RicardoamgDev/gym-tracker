# Periodización opcional — Entrega 1 (base opcional) · Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Agregar a GymTracker un módulo de periodización anual **opcional**: plantilla cargada, biblioteca y activación, tarjeta "Hoy", sesión vinculada al plan con RIR y comparación contra objetivo, y acciones pausar / retomar / saltar bloque / mover macrociclo / reiniciar / desactivar, sin cambiar nada de la app para quien no lo active.

**Architecture:** La plantilla vive en tablas (`program_templates` → `template_blocks` / `template_days` → `template_items`). Tres clases PHP puras calculan todo en el momento: `PlanCalendar` (fecha ↔ semana del plan, con pausas y desplazamientos), `PlanPosition` (semana → macro, bloque, descarga, test) y `Prescriber` (series, %, kg, RIR y contactos de cada ítem). `ProgramService` las alimenta desde la base y lo exponen `ProgramController`, `ProgramTemplateController`, `ExerciseMaxController` y campos nuevos opcionales de `WorkoutController`. En el frontend, páginas nuevas en `pages/` y componentes en `components/program/`; las pantallas existentes solo reciben un punto de conexión.

**Tech Stack:** Laravel 11 + Sanctum + PHPUnit (SQLite en memoria en tests, MySQL en producción) · React 18 + Vite + Ant Design 5 + dayjs.

**Spec:** `docs/superpowers/specs/2026-12-17-periodizacion-opcional-design.md`

---

## Convenciones para quien implemente

- Todo el texto visible y los comentarios van en **español**, como el resto del repo.
- Los tests del backend se corren desde `backend/`: `php artisan test --filter=NombreDelTest`.
- El frontend no tiene tests: se verifica con `pnpm --dir frontend build` y en el navegador (tarea 17).
- `stats/weekly-volume` usa `DATE_FORMAT` (solo MySQL): **no** se testea en SQLite.
- Fechas de los tests: el **lunes 2027-01-04** es la semana 1. Semanas: 01-11 = 2, 01-18 = 3, 01-25 = 4 (descarga), 03-01 = 9, 03-29 = 13 (transición), 04-05 = 14 (macro 2).
- Cada commit termina con la línea `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Mapa de archivos

**Backend — crear**
| Archivo | Responsabilidad |
|---|---|
| `database/migrations/2026_12_17_000001_create_program_template_tables.php` | Tablas de plantilla |
| `database/migrations/2026_12_17_000002_create_user_program_tables.php` | `user_programs`, `program_adjustments`, `exercise_maxes` |
| `database/migrations/2026_12_17_000003_add_program_fields_to_workouts.php` | Columnas nuevas en `workouts` y `workout_sets` |
| `database/migrations/2026_12_17_000004_seed_hybrid_annual_template.php` | Carga la plantilla anual |
| `database/seeders/HybridAnnualTemplate.php` | Datos de la plantilla + `install()` idempotente |
| `app/Models/{ProgramTemplate,TemplateBlock,TemplateDay,TemplateItem,UserProgram,ProgramAdjustment,ExerciseMax}.php` | Modelos |
| `app/Services/Periodization/PlanPosition.php` | Semana → posición (puro) |
| `app/Services/Periodization/PlanCalendar.php` | Fecha ↔ semana con ajustes (puro) |
| `app/Services/Periodization/Prescriber.php` | Prescripción de un ítem (puro) |
| `app/Services/Periodization/ProgramService.php` | Orquestación con base de datos |
| `app/Http/Controllers/Api/{ProgramTemplateController,ProgramController,ExerciseMaxController}.php` | API |
| `tests/Unit/Periodization/{PlanPositionTest,PlanCalendarTest,PrescriberTest}.php` | Lógica pura |
| `tests/Feature/Program/ProgramTestHelpers.php` | Trait de ayuda |
| `tests/Feature/Program/{TemplateSeedTest,ProgramActivationTest,ProgramLifecycleTest,ProgramTodayTest,ProgramTemplateApiTest,ProgramWorkoutLinkTest,ProgramModuleOffTest}.php` | API |

**Backend — modificar:** `app/Models/{User,Workout,WorkoutSet}.php`, `app/Http/Controllers/Api/WorkoutController.php`, `routes/api.php`.

**Frontend — crear:** `src/utils/program.js`, `src/components/program/{RichText,PrescriptionList,TodayCard,ActivateModal,MoveMacroModal,PlanSessionLogger}.jsx`, `src/pages/{ProgramLibrary,ProgramTemplateDetail,ActiveProgram}.jsx`.

**Frontend — modificar:** `src/api/client.js`, `src/App.jsx`, `src/pages/Dashboard.jsx`, `src/pages/LogWorkout.jsx`, `src/pages/History.jsx`.

---

### Task 1: Esquema y modelos

**Files:**
- Create: las 3 primeras migraciones y los 7 modelos de la tabla de arriba
- Modify: `backend/app/Models/User.php`, `backend/app/Models/Workout.php`, `backend/app/Models/WorkoutSet.php`
- Test: `backend/tests/Feature/Program/TemplateSeedTest.php` (primer test)

- [ ] **Step 1: Escribir el test que falla**

`backend/tests/Feature/Program/TemplateSeedTest.php`:

```php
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
```

- [ ] **Step 2: Correrlo y ver que falla**

Run: `php artisan test --filter=TemplateSeedTest`
Expected: FAIL, "Falta la tabla program_templates".

- [ ] **Step 3: Migración de plantilla**

`backend/database/migrations/2026_12_17_000001_create_program_template_tables.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plantillas de periodización: plan > macrociclo > bloque > semana > sesión > ejercicio.
 * Una fila de template_items es un ejercicio prescrito para un día y un bloque.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_templates', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('name', 150);
            $t->text('description')->nullable();
            $t->text('rationale')->nullable();
            $t->unsignedTinyInteger('weeks_per_macro');
            $t->unsignedTinyInteger('macro_count');
            $t->unsignedTinyInteger('transition_weeks')->default(0);
            $t->timestamps();
        });

        Schema::create('template_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('program_template_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('position');
            $t->string('name', 80);
            $t->string('goal', 255)->nullable();
            $t->text('note')->nullable();
            $t->unsignedTinyInteger('weeks');
            $t->unsignedTinyInteger('deload_week')->nullable();
            $t->timestamps();
            $t->unique(['program_template_id', 'position']);
        });

        Schema::create('template_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('program_template_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday'); // 1 = lunes … 7 = domingo
            $t->string('name', 120);
            $t->string('kind', 20); // strength | activity | rest
            $t->string('description', 255)->nullable();
            $t->timestamps();
            $t->unique(['program_template_id', 'weekday']);
        });

        Schema::create('template_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('template_day_id')->constrained()->cascadeOnDelete();
            $t->foreignId('template_block_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('position');
            $t->string('exercise_name', 150);
            $t->string('muscle_group', 60)->nullable(); // para crear el ejercicio si falta
            $t->string('role', 20);                     // main | accessory | plyo | cardio | other
            $t->unsignedTinyInteger('sets')->nullable();
            $t->unsignedSmallInteger('reps_min')->nullable();
            $t->unsignedSmallInteger('reps_max')->nullable();
            $t->boolean('per_side')->default(false);
            $t->decimal('pct_start', 5, 2)->nullable();
            $t->decimal('pct_end', 5, 2)->nullable();
            $t->unsignedTinyInteger('rir_min')->nullable();
            $t->unsignedTinyInteger('rir_max')->nullable();
            $t->string('progression', 20)->default('none'); // percent | double | fixed | none
            $t->unsignedTinyInteger('contacts_per_rep')->nullable();
            $t->unsignedSmallInteger('duration_minutes')->nullable();
            $t->string('interval_spec', 40)->nullable();
            $t->string('deload_rule', 10)->default('scale'); // scale | keep | drop
            $t->string('note', 255)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_items');
        Schema::dropIfExists('template_days');
        Schema::dropIfExists('template_blocks');
        Schema::dropIfExists('program_templates');
    }
};
```

- [ ] **Step 4: Migración de la instancia del usuario**

`backend/database/migrations/2026_12_17_000002_create_user_program_tables.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_programs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('program_template_id')->constrained();
            $t->date('start_date');                      // siempre lunes
            $t->string('status', 20)->default('active'); // active | paused | finished | deactivated
            $t->date('paused_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });

        // Cada ajuste dice: "desde effective_date, ese lunes es la semana plan_week".
        // shift_weeks se calcula al crearlo (ver PlanCalendar::shiftToMake).
        Schema::create('program_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_program_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20); // pause | resume | move | skip_block
            $t->unsignedSmallInteger('plan_week');
            $t->date('effective_date');
            $t->smallInteger('shift_weeks')->default(0);
            $t->json('meta')->nullable();
            $t->timestamps();
        });

        Schema::create('exercise_maxes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $t->decimal('one_rm', 6, 2);
            $t->string('source', 20); // initial | test | epley | manual
            $t->date('measured_on');
            $t->foreignId('user_program_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['user_id', 'exercise_id', 'measured_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_maxes');
        Schema::dropIfExists('program_adjustments');
        Schema::dropIfExists('user_programs');
    }
};
```

- [ ] **Step 5: Migración aditiva de sesiones**

`backend/database/migrations/2026_12_17_000003_add_program_fields_to_workouts.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos opcionales: con el módulo apagado todas las sesiones quedan
 * type = strength y sin vínculo, igual que hasta ahora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workouts', function (Blueprint $t) {
            $t->string('type', 20)->default('strength');
            $t->foreignId('user_program_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('program_week')->nullable();
            $t->foreignId('template_day_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('workout_sets', function (Blueprint $t) {
            $t->unsignedTinyInteger('rir')->nullable();
            $t->foreignId('template_item_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('target_reps')->nullable();
            $t->decimal('target_weight', 6, 2)->nullable();
            $t->unsignedTinyInteger('target_rir')->nullable();
            $t->decimal('target_pct', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workout_sets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('template_item_id');
            $t->dropColumn(['rir', 'target_reps', 'target_weight', 'target_rir', 'target_pct']);
        });
        Schema::table('workouts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_program_id');
            $t->dropConstrainedForeignId('template_day_id');
            $t->dropColumn(['type', 'program_week']);
        });
    }
};
```

- [ ] **Step 6: Modelos nuevos**

`backend/app/Models/ProgramTemplate.php`:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramTemplate extends Model
{
    protected $fillable = [
        'slug', 'name', 'description', 'rationale', 'weeks_per_macro', 'macro_count', 'transition_weeks',
    ];

    public function blocks(): HasMany
    {
        return $this->hasMany(TemplateBlock::class)->orderBy('position');
    }

    public function days(): HasMany
    {
        return $this->hasMany(TemplateDay::class)->orderBy('weekday');
    }
}
```

`backend/app/Models/TemplateBlock.php`:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TemplateBlock extends Model
{
    protected $fillable = ['program_template_id', 'position', 'name', 'goal', 'note', 'weeks', 'deload_week'];
}
```

`backend/app/Models/TemplateDay.php`:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplateDay extends Model
{
    protected $fillable = ['program_template_id', 'weekday', 'name', 'kind', 'description'];

    public function template(): BelongsTo
    {
        return $this->belongsTo(ProgramTemplate::class, 'program_template_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TemplateItem::class)->orderBy('position');
    }
}
```

`backend/app/Models/TemplateItem.php`:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateItem extends Model
{
    protected $fillable = [
        'template_day_id', 'template_block_id', 'position', 'exercise_name', 'muscle_group', 'role',
        'sets', 'reps_min', 'reps_max', 'per_side', 'pct_start', 'pct_end', 'rir_min', 'rir_max',
        'progression', 'contacts_per_rep', 'duration_minutes', 'interval_spec', 'deload_rule', 'note',
    ];

    protected $casts = [
        'per_side'  => 'boolean',
        'pct_start' => 'float',
        'pct_end'   => 'float',
    ];

    public function day(): BelongsTo
    {
        return $this->belongsTo(TemplateDay::class, 'template_day_id');
    }
}
```

`backend/app/Models/UserProgram.php`:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserProgram extends Model
{
    protected $fillable = ['user_id', 'program_template_id', 'start_date', 'status', 'paused_at', 'finished_at'];

    protected $casts = [
        'start_date'  => 'date',
        'paused_at'   => 'date',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ProgramTemplate::class, 'program_template_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(ProgramAdjustment::class)->orderBy('id');
    }

    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class);
    }
}
```

`backend/app/Models/ProgramAdjustment.php`:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProgramAdjustment extends Model
{
    protected $fillable = ['user_program_id', 'type', 'plan_week', 'effective_date', 'shift_weeks', 'meta'];

    protected $casts = [
        'effective_date' => 'date',
        'meta'           => 'array',
    ];
}
```

`backend/app/Models/ExerciseMax.php`:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExerciseMax extends Model
{
    protected $fillable = ['user_id', 'exercise_id', 'one_rm', 'source', 'measured_on', 'user_program_id'];

    protected $casts = [
        'one_rm'      => 'float',
        'measured_on' => 'date:Y-m-d',
    ];

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
```

- [ ] **Step 7: Modelos existentes**

En `backend/app/Models/User.php`, debajo de `workouts()`:

```php
    public function programs()     { return $this->hasMany(UserProgram::class); }
    public function exerciseMaxes() { return $this->hasMany(ExerciseMax::class); }
```

En `backend/app/Models/Workout.php`, reemplazar `$fillable`:

```php
    protected $fillable = [
        'user_id', 'name', 'date', 'started_at', 'ended_at', 'duration_minutes', 'notes',
        'type', 'user_program_id', 'program_week', 'template_day_id',
    ];

    // Valor por defecto también en memoria (antes de releer de la base).
    protected $attributes = ['type' => 'strength'];
```

En `backend/app/Models/WorkoutSet.php`, reemplazar `$fillable` y `$casts`:

```php
    protected $fillable = [
        'workout_id', 'exercise_id', 'set_number', 'reps', 'weight',
        'rir', 'template_item_id', 'target_reps', 'target_weight', 'target_rir', 'target_pct',
    ];
    protected $casts = ['weight' => 'float', 'target_weight' => 'float', 'target_pct' => 'float'];
```

- [ ] **Step 8: Correr el test y la suite completa**

Run: `php artisan test`
Expected: PASS (los 10 tests anteriores + los 2 nuevos).

- [ ] **Step 9: Commit**

```bash
git add backend/database/migrations/2026_12_17_00000{1,2,3}_*.php backend/app/Models backend/tests/Feature/Program/TemplateSeedTest.php
git commit -m "feat(periodizacion): esquema y modelos del módulo opcional"
```

---

### Task 2: Plantilla anual (datos semilla)

**Files:**
- Create: `backend/database/seeders/HybridAnnualTemplate.php`, `backend/database/migrations/2026_12_17_000004_seed_hybrid_annual_template.php`
- Test: `backend/tests/Feature/Program/TemplateSeedTest.php` (agregar tests)

- [ ] **Step 1: Agregar los tests que fallan**

Agregar a `TemplateSeedTest` (y los `use` de `App\Models\ProgramTemplate`, `App\Models\TemplateItem`, `Database\Seeders\HybridAnnualTemplate`):

```php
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
```

(La semana 3 de Lower A suma 30 contactos de la tabla; los CMJ de contraste de la sentadilla van como nota del ejercicio.)

- [ ] **Step 2: Correrlos y ver que fallan**

Run: `php artisan test --filter=TemplateSeedTest`
Expected: FAIL, "Class Database\Seeders\HybridAnnualTemplate not found".

- [ ] **Step 3: Datos de la plantilla**

`backend/database/seeders/HybridAnnualTemplate.php`:

```php
<?php
namespace Database\Seeders;

use App\Models\ProgramTemplate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Plantilla "Periodización híbrida anual": 4 macrociclos de 12 semanas
 * (acumulación, transformación, realización) con 1 semana de transición.
 *
 * install() es idempotente: si la plantilla ya existe solo actualiza sus
 * textos; nunca recrea los ítems, porque workout_sets apunta a sus ids.
 */
class HybridAnnualTemplate
{
    public const SLUG = 'hibrida-anual';

    public static function install(): ProgramTemplate
    {
        $d = self::data();

        return DB::transaction(function () use ($d) {
            $tpl = ProgramTemplate::firstOrNew(['slug' => $d['slug']]);
            $isNew = !$tpl->exists;
            $tpl->fill(Arr::only($d, ['name', 'description', 'rationale', 'weeks_per_macro', 'macro_count', 'transition_weeks']))->save();
            if (!$isNew) {
                return $tpl;
            }

            $blocks = [];
            foreach ($d['blocks'] as $b) {
                $blocks[$b['position']] = $tpl->blocks()->create($b);
            }
            foreach ($d['days'] as $day) {
                $items = $day['items'] ?? [];
                unset($day['items']);
                $dayModel = $tpl->days()->create($day);
                foreach ($items as $i => $item) {
                    $perBlock = $item['blocks'];
                    unset($item['blocks']);
                    foreach ($perBlock as $blockPos => $rx) {
                        $dayModel->items()->create(array_merge($item, $rx, [
                            'template_block_id' => $blocks[$blockPos]->id,
                            'position'          => $i + 1,
                        ]));
                    }
                }
            }
            return $tpl;
        });
    }

    /** Series × reps, % [inicio, fin] y RIR [mín, máx]; omite lo que no aplica. */
    private static function rx(int $sets, int|array $reps, ?array $pct = null, ?array $rir = null, ?string $note = null): array
    {
        $reps = (array) $reps;
        return array_filter([
            'sets'      => $sets,
            'reps_min'  => $reps[0],
            'reps_max'  => $reps[1] ?? $reps[0],
            'pct_start' => $pct[0] ?? null,
            'pct_end'   => $pct[1] ?? null,
            'rir_min'   => $rir[0] ?? null,
            'rir_max'   => $rir[1] ?? ($rir[0] ?? null),
            'note'      => $note,
        ], fn ($v) => $v !== null);
    }

    /** La misma prescripción en los 3 bloques. */
    private static function same(array $rx): array
    {
        return [1 => $rx, 2 => $rx, 3 => $rx];
    }

    private static function item(string $name, ?string $group, string $role, string $progression, array $blocks, array $extra = []): array
    {
        return array_merge([
            'exercise_name' => $name,
            'muscle_group'  => $group,
            'role'          => $role,
            'progression'   => $progression,
            'deload_rule'   => 'scale',
            'blocks'        => $blocks,
        ], $extra);
    }

    public static function data(): array
    {
        $mainRir = [1 => [2, 3], 2 => [1, 2], 3 => [2]];
        $plyo = fn (string $name, array $blocks, array $extra = []) =>
            self::item($name, 'Piernas', 'plyo', 'none', $blocks, array_merge(['contacts_per_rep' => 1], $extra));
        $basket = self::item('Básquet', null, 'other', 'none', self::same(['duration_minutes' => 60]), ['deload_rule' => 'keep']);
        $hangClean = self::item('Hang power clean', 'Piernas', 'main', 'percent', [
            1 => self::rx(5, 3, [80, 85], $mainRir[1]),
            2 => self::rx(5, 2, [85, 90], $mainRir[2]),
            3 => self::rx(6, [1, 2], [90, 95], $mainRir[3]),
        ]);

        $upperA = [
            self::item('Press banca', 'Pecho', 'main', 'percent', [
                1 => self::rx(4, 5, [75, 82], $mainRir[1]),
                2 => self::rx(4, 3, [85, 90], $mainRir[2]),
                3 => self::rx(3, 2, [90, 95], $mainRir[3]),
            ], ['note' => 'Pesada']),
            self::item('Press inclinado', 'Pecho', 'accessory', 'double', self::same(self::rx(3, [6, 8], null, [2]))),
            self::item('Dominadas', 'Espalda', 'accessory', 'double', [
                1 => self::rx(3, 4, null, null, 'Negativas de 4 s'),
                2 => self::rx(4, [4, 5]),
                3 => self::rx(3, 6, null, null, 'O con lastre'),
            ]),
            self::item('Remo en máquina', 'Espalda', 'accessory', 'double', self::same(self::rx(3, [8, 10], null, [2]))),
            self::item('Extensión de tríceps sobre la cabeza', 'Tríceps', 'accessory', 'double', self::same(self::rx(3, [10, 12], null, [1, 2]))),
            self::item('Curl de bíceps', 'Bíceps', 'accessory', 'double', self::same(self::rx(3, [10, 12], null, [1, 2]))),
            $basket,
        ];

        $lowerA = [
            $plyo('Squat jump (SJ)', [1 => self::rx(3, 3), 2 => self::rx(3, 3)]),
            $plyo('CMJ', [1 => self::rx(3, 3), 2 => self::rx(4, 3), 3 => self::rx(3, 3)]),
            $plyo('Salto largo', [1 => self::rx(3, 3), 2 => self::rx(4, 3), 3 => self::rx(3, 3)]),
            $plyo('Drop jump 30 cm', [1 => self::rx(3, 4), 2 => self::rx(4, 4)]),
            $plyo('Drop jump 40 cm', [3 => self::rx(4, 3)]),
            $plyo('Pogos', [2 => self::rx(1, 8)]),
            $hangClean,
            self::item('Sentadilla', 'Piernas', 'main', 'percent', [
                1 => self::rx(4, 5, [72, 82], $mainRir[1]),
                2 => self::rx(4, 3, [85, 92], $mainRir[2]),
                3 => self::rx(3, 2, [90, 95], $mainRir[3], '+ 2 CMJ tras cada serie'),
            ]),
            self::item('Peso muerto rumano', 'Piernas', 'main', 'percent', [
                1 => self::rx(3, 6, [78, 84], $mainRir[1]),
                2 => self::rx(3, 5, [85, 90], $mainRir[2]),
                3 => self::rx(2, 5, [85], $mainRir[3]),
            ]),
            self::item('Extensión lumbar a 45°', 'Espalda', 'accessory', 'double', self::same(self::rx(2, [10, 15], null, [2]))),
            self::item('Elevación de talones', 'Pantorrillas', 'accessory', 'double', self::same(self::rx(3, [10, 12], null, null, 'Bajada de 3 s'))),
        ];

        $upperB = [
            self::item('Press banca', 'Pecho', 'main', 'percent', [
                1 => self::rx(3, 8, [68, 72], $mainRir[1]),
                2 => self::rx(3, 6, [72, 77], $mainRir[2]),
                3 => self::rx(3, 5, [70], $mainRir[3], 'Volumen · máxima velocidad'),
            ], ['note' => 'Volumen']),
            self::item('Jalón neutro', 'Espalda', 'accessory', 'double', self::same(self::rx(3, [8, 10], null, [1, 2]))),
            self::item('Remo seven', 'Espalda', 'accessory', 'double', self::same(self::rx(3, 10, null, [1, 2]))),
            self::item('Elevaciones laterales', 'Hombros', 'accessory', 'double', self::same(self::rx(4, [12, 15], null, [1, 2]))),
            self::item('Deltoide posterior', 'Hombros', 'accessory', 'double', self::same(self::rx(3, [12, 15], null, [1, 2]))),
            self::item('Curl de bíceps', 'Bíceps', 'accessory', 'double', self::same(self::rx(2, 12, null, [1, 2]))),
            self::item('Curl de antebrazo', 'Bíceps', 'accessory', 'double', self::same(self::rx(2, 15, null, [1, 2]))),
            $basket,
        ];

        $thursday = [
            self::item('Zona 2 en bici', null, 'cardio', 'none', [
                1 => ['duration_minutes' => 30], 2 => ['duration_minutes' => 40], 3 => ['duration_minutes' => 30],
            ], ['deload_rule' => 'keep']),
            self::item('Movilidad, tobillo y core', null, 'other', 'none', self::same([]), ['deload_rule' => 'keep']),
        ];

        $friday = [
            $basket,
            self::item('HIIT en bici', null, 'cardio', 'none', [
                1 => self::rx(2, 6), 2 => self::rx(3, 6), 3 => self::rx(2, 8),
            ], ['deload_rule' => 'drop', 'interval_spec' => '15 s / 15 s']),
        ];

        $lowerB = [
            $plyo('Saltos con carrera', [1 => self::rx(4, 3), 2 => self::rx(5, 3), 3 => self::rx(6, 2)]),
            $plyo('Salto a una pierna', [1 => self::rx(3, 3), 2 => self::rx(4, 3), 3 => self::rx(3, 3)], ['per_side' => true]),
            $plyo('Drop jump + salto largo', [2 => self::rx(3, 2), 3 => self::rx(3, 2)]),
            $plyo('Pogos', [1 => self::rx(2, 8), 2 => self::rx(2, 8), 3 => self::rx(1, 10)]),
            self::item('Lanzamiento de balón medicinal', 'Core', 'other', 'none', self::same(self::rx(3, 5)),
                ['note' => 'No cuenta como contacto']),
            $hangClean,
            self::item('Hip thrust', 'Glúteos', 'main', 'percent', [
                1 => self::rx(3, 8, [75, 80], $mainRir[1]),
                2 => self::rx(3, 6, [82, 87], $mainRir[2]),
                3 => self::rx(2, 5, [80], $mainRir[3], 'Explosivo'),
            ]),
            self::item('Belt squat', 'Piernas', 'main', 'fixed', [
                1 => self::rx(3, 6, null, [2]),
                2 => self::rx(3, 5, null, [2]),
                3 => self::rx(2, 5, null, [2], 'Rápido'),
            ], ['note' => 'O sentadilla búlgara']),
            self::item('Nórdico', 'Piernas', 'accessory', 'double', self::same(self::rx(3, [4, 6]))),
            self::item('Banda de tobillo (eversión e inversión)', 'Pantorrillas', 'accessory', 'double',
                self::same(self::rx(2, 15)), ['per_side' => true]),
            self::item('Pallof', 'Core', 'accessory', 'double', self::same(self::rx(3, 10)), ['per_side' => true]),
        ];

        return [
            'slug'             => self::SLUG,
            'name'             => 'Periodización híbrida anual — fuerza, potencia y salto',
            'description'      => 'Plan de 52 semanas: cuatro macrociclos de 12 semanas (acumulación, transformación y realización) '
                                . 'separados por una semana de transición. Combina fuerza, pliometría, básquet y cardio.',
            'rationale'        => self::rationale(),
            'weeks_per_macro'  => 12,
            'macro_count'      => 4,
            'transition_weeks' => 1,
            'blocks' => [
                ['position' => 1, 'name' => 'Acumulación', 'goal' => 'Volumen y base, cargas moderadas', 'weeks' => 4, 'deload_week' => 4,
                 'note' => 'Construye la base: más series y repeticiones con cargas moderadas para ganar tejido, técnica y capacidad de trabajo.'],
                ['position' => 2, 'name' => 'Transformación', 'goal' => 'Fuerza máxima: menos reps, más carga', 'weeks' => 4, 'deload_week' => 4,
                 'note' => 'Convierte esa base en fuerza máxima: menos repeticiones, más carga y RIR más bajo.'],
                ['position' => 3, 'name' => 'Realización', 'goal' => 'Potencia y salto: poco volumen, máxima velocidad', 'weeks' => 4, 'deload_week' => 4,
                 'note' => 'Expresa la fuerza como potencia: poco volumen, cargas altas movidas a máxima velocidad y saltos de calidad, nunca al fallo. Su última semana combina descarga y test.'],
            ],
            'days' => [
                ['weekday' => 1, 'name' => 'Upper A', 'kind' => 'strength', 'description' => 'Tren superior pesado + básquet (1 h)', 'items' => $upperA],
                ['weekday' => 2, 'name' => 'Lower A', 'kind' => 'strength', 'description' => 'Fuerza de piernas + pliometría', 'items' => $lowerA],
                ['weekday' => 3, 'name' => 'Upper B', 'kind' => 'strength', 'description' => 'Tren superior de volumen + básquet (1 h)', 'items' => $upperB],
                ['weekday' => 4, 'name' => 'Zona 2 + movilidad', 'kind' => 'activity', 'description' => 'Zona 2 en bici, movilidad, tobillo y core', 'items' => $thursday],
                ['weekday' => 5, 'name' => 'Básquet + HIIT', 'kind' => 'activity', 'description' => 'Básquet (1 h) y después HIIT en bici', 'items' => $friday],
                ['weekday' => 6, 'name' => 'Lower B', 'kind' => 'strength', 'description' => 'Potencia de piernas + pliometría', 'items' => $lowerB],
                ['weekday' => 7, 'name' => 'Descanso', 'kind' => 'rest', 'description' => 'Descanso', 'items' => []],
            ],
        ];
    }

    private static function rationale(): string
    {
        return <<<'MD'
**Periodización híbrida.** Este programa combina dos modelos. A gran escala sigue una periodización **por bloques** (Issurin): cada macrociclo de 12 semanas encadena tres bloques de 4 semanas —acumulación, transformación y realización— y cada uno concentra el estímulo en una cualidad para llevarla luego a la siguiente. Dentro de la semana aplica una **periodización ondulante diaria**: el mismo patrón se entrena con intensidades distintas (Upper A pesado y Upper B de volumen; Lower A de fuerza y Lower B de potencia), de modo que conviven el trabajo de fuerza y el de velocidad.

**Qué dice la evidencia.** El meta-análisis de Moesgaard et al. (2022, *Sports Medicine*), que comparó programas con el volumen igualado, encontró que periodizar produce algo más de fuerza máxima que no periodizar, con un efecto pequeño; en personas entrenadas el modelo ondulante tendió a superar al lineal, y no hubo diferencias en hipertrofia. La periodización no es magia: es una forma ordenada de sumar pequeñas ventajas.

**Fuerza + pliometría para el salto.** En básquet, combinar entrenamiento de fuerza con pliometría es lo que más mejora el salto vertical. Por eso cada día de pierna incluye saltos antes de la cargada, cuando el sistema nervioso está fresco.

**Cardio separado.** La zona 2 y el HIIT van en días distintos a los de pierna para no restarle potencia al salto.

**Descargas.** Cada cuarta semana baja el volumen un 40 % y vuelve a la intensidad de la primera semana del bloque: permite asimilar el trabajo y llegar fresco al bloque siguiente. La semana 12 combina descarga y test.
MD;
    }
}
```

- [ ] **Step 4: Migración que la instala**

`backend/database/migrations/2026_12_17_000004_seed_hybrid_annual_template.php`:

```php
<?php

use App\Models\ProgramTemplate;
use Database\Seeders\HybridAnnualTemplate;
use Illuminate\Database\Migrations\Migration;

/** Carga la plantilla anual. Idempotente, como seed_global_exercises. */
return new class extends Migration
{
    public function up(): void
    {
        HybridAnnualTemplate::install();
    }

    public function down(): void
    {
        ProgramTemplate::where('slug', HybridAnnualTemplate::SLUG)->delete();
    }
};
```

- [ ] **Step 5: Correr los tests**

Run: `php artisan test --filter=TemplateSeedTest`
Expected: PASS (5 tests).

- [ ] **Step 6: Commit**

```bash
git add backend/database/seeders/HybridAnnualTemplate.php backend/database/migrations/2026_12_17_000004_seed_hybrid_annual_template.php backend/tests/Feature/Program/TemplateSeedTest.php
git commit -m "feat(periodizacion): plantilla anual híbrida como datos semilla"
```

---

### Task 3: `PlanPosition` (semana → posición)

**Files:**
- Create: `backend/app/Services/Periodization/PlanPosition.php`
- Test: `backend/tests/Unit/Periodization/PlanPositionTest.php`

- [ ] **Step 1: Escribir el test que falla**

```php
<?php

namespace Tests\Unit\Periodization;

use App\Services\Periodization\PlanPosition;
use PHPUnit\Framework\TestCase;

class PlanPositionTest extends TestCase
{
    private array $shape = [
        'weeks_per_macro' => 12, 'macro_count' => 4, 'transition_weeks' => 1,
        'blocks' => [
            ['position' => 1, 'weeks' => 4, 'deload_week' => 4],
            ['position' => 2, 'weeks' => 4, 'deload_week' => 4],
            ['position' => 3, 'weeks' => 4, 'deload_week' => 4],
        ],
    ];

    public function test_semana_1_es_bloque_1_semana_1_de_carga(): void
    {
        $p = PlanPosition::at(1, $this->shape);
        $this->assertSame([1, 1, 1, false, false, false], [$p['macro'], $p['block'], $p['week_in_block'], $p['is_deload'], $p['is_test'], $p['is_transition']]);
        $this->assertSame(3, $p['load_weeks']);
    }

    public function test_semana_4_es_descarga_y_semana_12_descarga_con_test(): void
    {
        $this->assertTrue(PlanPosition::at(4, $this->shape)['is_deload']);
        $p12 = PlanPosition::at(12, $this->shape);
        $this->assertSame([3, 4, true, true], [$p12['block'], $p12['week_in_block'], $p12['is_deload'], $p12['is_test']]);
    }

    public function test_semanas_de_transicion(): void
    {
        foreach ([13, 26, 39, 52] as $w) {
            $this->assertTrue(PlanPosition::at($w, $this->shape)['is_transition'], "semana $w");
        }
    }

    public function test_el_macro_2_empieza_en_la_semana_14(): void
    {
        $p = PlanPosition::at(14, $this->shape);
        $this->assertSame([2, 1, 1, 1], [$p['macro'], $p['week_in_macro'], $p['block'], $p['week_in_block']]);
        $this->assertTrue(PlanPosition::at(25, $this->shape)['is_test']);
        $this->assertSame(14, PlanPosition::firstWeekOfMacro(2, $this->shape));
        $this->assertSame(52, PlanPosition::totalWeeks($this->shape));
    }

    public function test_destino_al_saltar_bloque(): void
    {
        $target = fn (int $w) => PlanPosition::skipTarget(PlanPosition::at($w, $this->shape), $this->shape);
        $this->assertSame(5, $target(2));
        $this->assertSame(9, $target(6));
        $this->assertSame(12, $target(9));   // desde el bloque 3 va a la semana de test
        $this->assertNull($target(12));      // ya está en el test
        $this->assertNull($target(13));      // transición
        $this->assertSame(18, $target(15));  // macro 2
    }
}
```

- [ ] **Step 2: Correrlo y ver que falla**

Run: `php artisan test --filter=PlanPositionTest`
Expected: FAIL, "Class App\Services\Periodization\PlanPosition not found".

- [ ] **Step 3: Implementar**

`backend/app/Services/Periodization/PlanPosition.php`:

```php
<?php
namespace App\Services\Periodization;

/**
 * Traduce una semana del plan (1..N) a su lugar en la estructura:
 * macrociclo, bloque, semana dentro del bloque, descarga, test o transición.
 * Puro: solo recibe la "forma" de la plantilla.
 *
 * $shape = [weeks_per_macro, macro_count, transition_weeks,
 *           blocks => [[position, weeks, deload_week], ...]]
 */
final class PlanPosition
{
    public static function cycle(array $shape): int
    {
        return $shape['weeks_per_macro'] + $shape['transition_weeks'];
    }

    public static function totalWeeks(array $shape): int
    {
        return self::cycle($shape) * $shape['macro_count'];
    }

    public static function firstWeekOfMacro(int $macro, array $shape): int
    {
        return ($macro - 1) * self::cycle($shape) + 1;
    }

    public static function at(int $planWeek, array $shape): array
    {
        $cycle = self::cycle($shape);
        $inMacro = ($planWeek - 1) % $cycle + 1;
        $base = [
            'plan_week' => $planWeek, 'macro' => intdiv($planWeek - 1, $cycle) + 1, 'week_in_macro' => $inMacro,
            'is_transition' => false, 'block' => null, 'week_in_block' => null, 'load_weeks' => null,
            'is_deload' => false, 'is_test' => false,
        ];
        if ($inMacro > $shape['weeks_per_macro']) {
            return array_merge($base, ['is_transition' => true]);
        }

        $start = 0;
        foreach ($shape['blocks'] as $b) {
            if ($inMacro <= $start + $b['weeks']) {
                $wb = $inMacro - $start;
                $deload = $b['deload_week'] ?? null;
                return array_merge($base, [
                    'block'         => $b['position'],
                    'week_in_block' => $wb,
                    'load_weeks'    => $deload ? $deload - 1 : $b['weeks'],
                    'is_deload'     => $deload !== null && $wb === $deload,
                    'is_test'       => $inMacro === $shape['weeks_per_macro'],
                ]);
            }
            $start += $b['weeks'];
        }
        // Semanas del macro que no cubre ningún bloque: se tratan como transición.
        return array_merge($base, ['is_transition' => true]);
    }

    /** Semana a la que lleva "Saltar al siguiente bloque", o null si no se puede. */
    public static function skipTarget(array $pos, array $shape): ?int
    {
        if ($pos['is_transition'] || $pos['is_test']) {
            return null;
        }
        $macroStart = ($pos['macro'] - 1) * self::cycle($shape);
        $start = 0;
        $last = array_key_last($shape['blocks']);
        foreach ($shape['blocks'] as $i => $b) {
            if ($b['position'] === $pos['block']) {
                return $i === $last
                    ? $macroStart + $shape['weeks_per_macro']
                    : $macroStart + $start + $b['weeks'] + 1;
            }
            $start += $b['weeks'];
        }
        return null;
    }
}
```

- [ ] **Step 4: Correr el test**

Run: `php artisan test --filter=PlanPositionTest`
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/Periodization/PlanPosition.php backend/tests/Unit/Periodization/PlanPositionTest.php
git commit -m "feat(periodizacion): posición de cada semana del plan"
```

---

### Task 4: `PlanCalendar` (fecha ↔ semana, pausas y desplazamientos)

**Files:**
- Create: `backend/app/Services/Periodization/PlanCalendar.php`
- Test: `backend/tests/Unit/Periodization/PlanCalendarTest.php`

Regla: `semana = semana_base(lunes de la fecha) − suma de shift_weeks` de los ajustes vigentes. Cada ajuste se crea con `shiftToMake($lunes, $semanaDeseada)`, así "desde ese lunes, la semana es la deseada".

- [ ] **Step 1: Escribir el test que falla**

```php
<?php

namespace Tests\Unit\Periodization;

use App\Services\Periodization\PlanCalendar;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class PlanCalendarTest extends TestCase
{
    private function cal(array $adj = []): PlanCalendar
    {
        return new PlanCalendar(CarbonImmutable::parse('2027-01-04'), $adj, 52);
    }

    private function week(PlanCalendar $c, string $date): array
    {
        return $c->weekAt(CarbonImmutable::parse($date));
    }

    private function adj(string $type, int $week, string $eff, int $shift, ?array $meta = null): array
    {
        return ['type' => $type, 'plan_week' => $week, 'effective_date' => $eff, 'shift_weeks' => $shift, 'meta' => $meta];
    }

    public function test_semanas_desde_el_inicio(): void
    {
        $c = $this->cal();
        $this->assertSame(['status' => 'active', 'plan_week' => 1], $this->week($c, '2027-01-04'));
        $this->assertSame(1, $this->week($c, '2027-01-10')['plan_week']); // domingo
        $this->assertSame(2, $this->week($c, '2027-01-11')['plan_week']);
        $this->assertSame('not_started', $this->week($c, '2027-01-03')['status']);
        $this->assertSame('finished', $this->week($c, '2028-01-03')['status']); // semana 53
    }

    public function test_pausa_congela_la_semana(): void
    {
        $c = $this->cal([$this->adj('pause', 3, '2027-01-20', 0)]);
        $this->assertSame(['status' => 'active', 'plan_week' => 3], $this->week($c, '2027-01-19'));
        $this->assertSame(['status' => 'paused', 'plan_week' => 3], $this->week($c, '2027-01-20'));
        $this->assertSame(['status' => 'paused', 'plan_week' => 3], $this->week($c, '2027-03-01'));
    }

    public function test_retomar_reinicia_la_semana_pausada_desde_su_lunes(): void
    {
        $paused = $this->cal([$this->adj('pause', 3, '2027-01-20', 0)]);
        $shift = $paused->shiftToMake(CarbonImmutable::parse('2027-02-08'), 3);
        $this->assertSame(3, $shift);

        $c = $this->cal([$this->adj('pause', 3, '2027-01-20', 0), $this->adj('resume', 3, '2027-02-08', $shift)]);
        $this->assertSame('paused', $this->week($c, '2027-02-07')['status']);
        $this->assertSame(['status' => 'active', 'plan_week' => 3], $this->week($c, '2027-02-10'));
        $this->assertSame(4, $this->week($c, '2027-02-15')['plan_week']);
    }

    public function test_retomar_en_la_misma_semana_no_corre_nada(): void
    {
        $paused = $this->cal([$this->adj('pause', 3, '2027-01-20', 0)]);
        $this->assertSame(0, $paused->shiftToMake(CarbonImmutable::parse('2027-01-18'), 3));
    }

    public function test_saltar_bloque(): void
    {
        $shift = $this->cal()->shiftToMake(CarbonImmutable::parse('2027-01-11'), 5);
        $this->assertSame(-3, $shift);
        $c = $this->cal([$this->adj('skip_block', 5, '2027-01-11', $shift)]);
        $this->assertSame(5, $this->week($c, '2027-01-13')['plan_week']);
        $this->assertSame(6, $this->week($c, '2027-01-18')['plan_week']);
    }

    public function test_mover_un_macrociclo_mas_tarde_alarga_la_transicion(): void
    {
        $this->assertSame('2027-04-05', $this->cal()->mondayOfWeek(14)->format('Y-m-d'));
        $shift = $this->cal()->shiftToMake(CarbonImmutable::parse('2027-04-19'), 14);
        $this->assertSame(2, $shift);

        $c = $this->cal([$this->adj('move', 14, '2027-04-19', $shift, ['gap_from' => '2027-04-05'])]);
        $this->assertSame(13, $this->week($c, '2027-03-29')['plan_week']);
        $this->assertSame(13, $this->week($c, '2027-04-05')['plan_week']);
        $this->assertSame(13, $this->week($c, '2027-04-12')['plan_week']);
        $this->assertSame(14, $this->week($c, '2027-04-19')['plan_week']);
        $this->assertSame('2027-04-19', $c->mondayOfWeek(14)->format('Y-m-d'));
    }

    public function test_mover_un_macrociclo_antes_acorta_la_transicion(): void
    {
        $shift = $this->cal()->shiftToMake(CarbonImmutable::parse('2027-03-29'), 14);
        $c = $this->cal([$this->adj('move', 14, '2027-03-29', $shift)]);
        $this->assertSame(14, $this->week($c, '2027-03-29')['plan_week']);
    }
}
```

- [ ] **Step 2: Correrlo y ver que falla**

Run: `php artisan test --filter=PlanCalendarTest`
Expected: FAIL, "Class App\Services\Periodization\PlanCalendar not found".

- [ ] **Step 3: Implementar**

`backend/app/Services/Periodization/PlanCalendar.php`:

```php
<?php
namespace App\Services\Periodization;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Fecha ↔ semana del plan. Puro: recibe la fecha de inicio (lunes), los
 * ajustes en orden de creación y el total de semanas.
 *
 *   semana = semana_base(lunes) − Σ shift_weeks (ajustes vigentes a esa fecha)
 *
 * - pause: desde effective_date el plan queda congelado en plan_week.
 * - resume / skip_block / move: desde effective_date se suma shift_weeks.
 * - move con meta.gap_from: entre gap_from y effective_date la semana es la
 *   transición previa (plan_week − 1): el macrociclo empieza más tarde.
 *
 * @phpstan-type Adj array{type:string,plan_week:int,effective_date:string,shift_weeks:int,meta:?array}
 */
final class PlanCalendar
{
    /** @param list<Adj> $adjustments */
    public function __construct(
        private CarbonImmutable $start,
        private array $adjustments,
        private int $totalWeeks,
    ) {
        $this->start = self::monday($start);
    }

    public static function monday(CarbonInterface $d): CarbonImmutable
    {
        return CarbonImmutable::parse($d->format('Y-m-d'))->startOfWeek(CarbonInterface::MONDAY);
    }

    private static function day(CarbonInterface $d): CarbonImmutable
    {
        return CarbonImmutable::parse($d->format('Y-m-d'));
    }

    private function baseWeek(CarbonImmutable $monday): int
    {
        $days = (int) round(($monday->getTimestamp() - $this->start->getTimestamp()) / 86400);
        return (int) floor($days / 7) + 1;
    }

    /** Suma de desplazamientos vigentes en la fecha (ignora pausas). */
    private function shiftAt(CarbonImmutable $d): int
    {
        $shift = 0;
        foreach ($this->adjustments as $a) {
            if ($a['type'] !== 'pause' && CarbonImmutable::parse($a['effective_date'])->lte($d)) {
                $shift += (int) $a['shift_weeks'];
            }
        }
        return $shift;
    }

    /** @return array{status:string,plan_week:?int} status: active | paused | not_started | finished */
    public function weekAt(CarbonInterface $date): array
    {
        $d = self::day($date);
        $paused = null;
        foreach ($this->adjustments as $a) {
            $eff = CarbonImmutable::parse($a['effective_date']);
            if ($a['type'] === 'pause') {
                if ($eff->lte($d)) {
                    $paused = (int) $a['plan_week'];
                }
            } elseif ($a['type'] === 'resume') {
                if ($eff->lte($d)) {
                    $paused = null;
                }
            } elseif (!empty($a['meta']['gap_from'])
                && CarbonImmutable::parse($a['meta']['gap_from'])->lte($d) && $eff->gt($d)) {
                return ['status' => 'active', 'plan_week' => (int) $a['plan_week'] - 1];
            }
        }
        if ($paused !== null) {
            return ['status' => 'paused', 'plan_week' => $paused];
        }

        $week = $this->baseWeek(self::monday($d)) - $this->shiftAt($d);
        if ($week < 1) {
            return ['status' => 'not_started', 'plan_week' => null];
        }
        if ($week > $this->totalWeeks) {
            return ['status' => 'finished', 'plan_week' => null];
        }
        return ['status' => 'active', 'plan_week' => $week];
    }

    /** shift_weeks que debe guardar un ajuste para que ese lunes sea $targetWeek. */
    public function shiftToMake(CarbonImmutable $monday, int $targetWeek): int
    {
        $monday = self::monday($monday);
        return $this->baseWeek($monday) - $this->shiftAt($monday) - $targetWeek;
    }

    /** Primer lunes en que se entrena esa semana, o null si se saltó o no llega. */
    public function mondayOfWeek(int $planWeek): ?CarbonImmutable
    {
        for ($i = 0; $i < $this->totalWeeks * 4; $i++) {
            $m = $this->start->addWeeks($i);
            $at = $this->weekAt($m);
            if ($at['status'] === 'finished') {
                return null;
            }
            if ($at['status'] === 'active' && $at['plan_week'] === $planWeek) {
                return $m;
            }
        }
        return null;
    }
}
```

- [ ] **Step 4: Correr el test**

Run: `php artisan test --filter=PlanCalendarTest`
Expected: PASS (7 tests).

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/Periodization/PlanCalendar.php backend/tests/Unit/Periodization/PlanCalendarTest.php
git commit -m "feat(periodizacion): calendario del plan con pausas y desplazamientos"
```

---

### Task 5: `Prescriber` (progresión, descargas y kg)

**Files:**
- Create: `backend/app/Services/Periodization/Prescriber.php`
- Test: `backend/tests/Unit/Periodization/PrescriberTest.php`

- [ ] **Step 1: Escribir el test que falla**

```php
<?php

namespace Tests\Unit\Periodization;

use App\Services\Periodization\Prescriber;
use PHPUnit\Framework\TestCase;

class PrescriberTest extends TestCase
{
    private function pos(int $wb): array
    {
        return ['plan_week' => $wb, 'macro' => 1, 'block' => 1, 'week_in_block' => $wb, 'load_weeks' => 3,
                'is_deload' => $wb === 4, 'is_test' => false, 'is_transition' => false];
    }

    private function squat(array $over = []): array
    {
        return array_merge(['id' => 7, 'exercise_name' => 'Sentadilla', 'role' => 'main', 'progression' => 'percent',
            'deload_rule' => 'scale', 'sets' => 4, 'reps_min' => 5, 'reps_max' => 5,
            'pct_start' => 72, 'pct_end' => 82, 'rir_min' => 2, 'rir_max' => 3], $over);
    }

    public function test_el_porcentaje_sube_en_pasos_iguales_y_vuelve_al_inicio_en_descarga(): void
    {
        $pcts = array_map(fn ($w) => Prescriber::prescribe($this->squat(), $this->pos($w))['target_pct'], [1, 2, 3, 4]);
        $this->assertSame([72.0, 77.0, 82.0, 72.0], $pcts);
        $this->assertSame(88.5, Prescriber::prescribe($this->squat(['pct_start' => 85, 'pct_end' => 92]), $this->pos(2))['target_pct']);
        $this->assertSame(70.0, Prescriber::prescribe($this->squat(['pct_start' => 70, 'pct_end' => null]), $this->pos(3))['target_pct']);
    }

    public function test_kg_desde_el_1rm_redondeado_a_2_5(): void
    {
        $kg = array_map(fn ($w) => Prescriber::prescribe($this->squat(), $this->pos($w), 145.0)['target_weight'], [1, 2, 3]);
        $this->assertSame([105.0, 112.5, 120.0], $kg);
        $this->assertSame(102.5, Prescriber::round25(103.7));
        $this->assertNull(Prescriber::prescribe($this->squat(), $this->pos(1))['target_weight']); // sin 1RM
    }

    public function test_descarga_resta_40_por_ciento_de_series_hacia_abajo_con_minimo_1(): void
    {
        $sets = fn (int $n) => Prescriber::prescribe($this->squat(['sets' => $n]), $this->pos(4))['sets'];
        $this->assertSame([2, 1, 3, 3, 1, 1], [$sets(4), $sets(3), $sets(5), $sets(6), $sets(2), $sets(1)]);
    }

    public function test_reglas_de_descarga_keep_y_drop(): void
    {
        $this->assertNull(Prescriber::prescribe($this->squat(['deload_rule' => 'drop']), $this->pos(4)));
        $this->assertNotNull(Prescriber::prescribe($this->squat(['deload_rule' => 'drop']), $this->pos(3)));
        $this->assertSame(4, Prescriber::prescribe($this->squat(['deload_rule' => 'keep']), $this->pos(4))['sets']);
    }

    public function test_contactos_de_salto_y_su_descarga(): void
    {
        $jump = ['exercise_name' => 'Salto a una pierna', 'role' => 'plyo', 'progression' => 'none', 'deload_rule' => 'scale',
                 'sets' => 3, 'reps_min' => 3, 'reps_max' => 3, 'per_side' => true, 'contacts_per_rep' => 1];
        $this->assertSame(18, Prescriber::prescribe($jump, $this->pos(1))['contacts']);
        $this->assertSame(6, Prescriber::prescribe($jump, $this->pos(4))['contacts']); // 1 serie × 3 × 2 lados
    }

    public function test_doble_progresion(): void
    {
        $acc = ['exercise_name' => 'Remo', 'role' => 'accessory', 'progression' => 'double', 'deload_rule' => 'scale',
                'sets' => 3, 'reps_min' => 8, 'reps_max' => 10, 'rir_min' => 2, 'rir_max' => 2];
        $set = fn ($w, $r, $rir) => ['weight' => $w, 'reps' => $r, 'rir' => $rir];

        $all = [$set(60, 10, 2), $set(60, 10, 2), $set(60, 10, 3)];
        $this->assertSame(62.5, Prescriber::prescribe($acc, $this->pos(1), null, $all)['target_weight']);

        $short = [$set(60, 10, 2), $set(60, 9, 2), $set(60, 10, 2)];
        $this->assertSame(60.0, Prescriber::prescribe($acc, $this->pos(1), null, $short)['target_weight']);

        $hard = [$set(60, 10, 2), $set(60, 10, 1), $set(60, 10, 2)];
        $this->assertSame(60.0, Prescriber::prescribe($acc, $this->pos(1), null, $hard)['target_weight']);

        $this->assertNull(Prescriber::prescribe($acc, $this->pos(1))['target_weight']); // sin historial
    }

    public function test_fixed_usa_el_ultimo_peso(): void
    {
        $belt = ['exercise_name' => 'Belt squat', 'role' => 'main', 'progression' => 'fixed', 'deload_rule' => 'scale',
                 'sets' => 3, 'reps_min' => 6, 'reps_max' => 6, 'rir_min' => 2, 'rir_max' => 2];
        $last = [['weight' => 160, 'reps' => 6, 'rir' => 2], ['weight' => 165, 'reps' => 6, 'rir' => 2]];
        $this->assertSame(165.0, Prescriber::prescribe($belt, $this->pos(1), null, $last)['target_weight']);
    }
}
```

- [ ] **Step 2: Correrlo y ver que falla**

Run: `php artisan test --filter=PrescriberTest`
Expected: FAIL, "Class App\Services\Periodization\Prescriber not found".

- [ ] **Step 3: Implementar**

`backend/app/Services/Periodization/Prescriber.php`:

```php
<?php
namespace App\Services\Periodization;

/**
 * Prescripción de un ítem de la plantilla para una semana concreta. Puro.
 *
 * - Carga (semanas 1..load_weeks): % = A + (B − A) × (semana − 1) / (load_weeks − 1).
 * - Descarga: % = A; series = max(1, floor(series × 0,6)) si deload_rule = scale;
 *   drop la quita; keep no la toca.
 * - kg: percent → 1RM × % redondeado a 2,5; double → último peso (+2,5 si
 *   todas las series llegaron al tope de reps con el RIR pedido); fixed → último peso.
 */
final class Prescriber
{
    public static function round25(float $kg): float
    {
        return round($kg / 2.5) * 2.5;
    }

    public static function prescribe(array $item, array $pos, ?float $oneRm = null, ?array $lastSets = null): ?array
    {
        $rule = $item['deload_rule'] ?? 'scale';
        if ($pos['is_deload'] && $rule === 'drop') {
            return null;
        }

        $sets = isset($item['sets']) ? (int) $item['sets'] : null;
        if ($sets !== null && $pos['is_deload'] && $rule === 'scale') {
            $sets = max(1, intdiv($sets * 6, 10));
        }

        $pct = self::pct($item, $pos);
        $weight = match ($item['progression'] ?? 'none') {
            'percent' => ($oneRm && $pct) ? self::round25($oneRm * $pct / 100) : null,
            'double'  => self::doubleProgression($item, $lastSets),
            'fixed'   => self::lastWeight($lastSets),
            default   => null,
        };

        $contacts = null;
        if (($item['role'] ?? null) === 'plyo' && $sets !== null) {
            $contacts = $sets * (int) ($item['reps_max'] ?? 0) * (int) ($item['contacts_per_rep'] ?? 1)
                * (!empty($item['per_side']) ? 2 : 1);
        }

        return [
            'template_item_id' => $item['id'] ?? null,
            'exercise_name'    => $item['exercise_name'],
            'role'             => $item['role'] ?? null,
            'progression'      => $item['progression'] ?? 'none',
            'sets'             => $sets,
            'reps_min'         => $item['reps_min'] ?? null,
            'reps_max'         => $item['reps_max'] ?? null,
            'per_side'         => !empty($item['per_side']),
            'target_pct'       => $pct,
            'target_weight'    => $weight,
            'rir_min'          => $item['rir_min'] ?? null,
            'rir_max'          => $item['rir_max'] ?? null,
            'contacts'         => $contacts,
            'duration_minutes' => $item['duration_minutes'] ?? null,
            'interval_spec'    => $item['interval_spec'] ?? null,
            'note'             => $item['note'] ?? null,
        ];
    }

    public static function pct(array $item, array $pos): ?float
    {
        if (!isset($item['pct_start'])) {
            return null;
        }
        $a = (float) $item['pct_start'];
        $b = isset($item['pct_end']) ? (float) $item['pct_end'] : $a;
        if ($pos['is_deload']) {
            return $a;
        }
        $loadWeeks = max(1, (int) ($pos['load_weeks'] ?? 3));
        $wb = min((int) $pos['week_in_block'], $loadWeeks);
        $steps = max(1, $loadWeeks - 1);
        return round($a + ($b - $a) * ($wb - 1) / $steps, 1);
    }

    private static function lastWeight(?array $last): ?float
    {
        if (!$last) {
            return null;
        }
        return (float) max(array_map(fn ($s) => (float) $s['weight'], $last));
    }

    private static function doubleProgression(array $item, ?array $last): ?float
    {
        $w = self::lastWeight($last);
        if ($w === null) {
            return null;
        }
        $top = $item['reps_max'] ?? null;
        $rir = $item['rir_min'] ?? null;
        foreach ($last as $s) {
            if ($top === null || (int) $s['reps'] < $top) {
                return $w;
            }
            if ($rir !== null && ($s['rir'] ?? null) !== null && (int) $s['rir'] < $rir) {
                return $w;
            }
        }
        return $w + 2.5;
    }
}
```

- [ ] **Step 4: Correr el test**

Run: `php artisan test --filter=PrescriberTest`
Expected: PASS (7 tests).

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/Periodization/Prescriber.php backend/tests/Unit/Periodization/PrescriberTest.php
git commit -m "feat(periodizacion): prescripción con progresión, descargas y redondeo"
```

---

### Task 6: Activar un plan (`ProgramService` + `ProgramController`)

**Files:**
- Create: `backend/app/Services/Periodization/ProgramService.php`, `backend/app/Http/Controllers/Api/ProgramController.php`, `backend/tests/Feature/Program/ProgramTestHelpers.php`, `backend/tests/Feature/Program/ProgramActivationTest.php`
- Modify: `backend/routes/api.php`

- [ ] **Step 1: Trait de ayuda para los tests**

`backend/tests/Feature/Program/ProgramTestHelpers.php`:

```php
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
```

- [ ] **Step 2: Escribir el test que falla**

`backend/tests/Feature/Program/ProgramActivationTest.php`:

```php
<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\ExerciseMax;
use App\Models\MuscleGroup;
use App\Models\User;
use App\Models\UserProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramActivationTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    public function test_activa_un_plan_con_sus_1rm_y_crea_los_ejercicios_que_faltan(): void
    {
        $this->travelTo('2027-01-06 10:00');
        $user = User::factory()->create();

        $this->activate($user, '2027-01-11')->assertCreated()
            ->assertJsonPath('program.status', 'active')
            ->assertJsonPath('program.start_date', '2027-01-11')
            ->assertJsonPath('program.state.status', 'not_started');

        $this->assertSame(1, UserProgram::where('user_id', $user->id)->count());
        $this->assertNotNull(Exercise::where('user_id', $user->id)->where('name', 'Hang power clean')->first());
        $this->assertNotNull(Exercise::where('user_id', $user->id)->where('name', 'Squat jump (SJ)')->first());
        $max = ExerciseMax::where('exercise_id', $this->exerciseId($user, 'Sentadilla'))->first();
        $this->assertSame([145.0, 'initial', '2027-01-06'], [$max->one_rm, $max->source, $max->measured_on->format('Y-m-d')]);
    }

    public function test_reusa_un_ejercicio_propio_aunque_cambien_mayusculas_y_acentos(): void
    {
        $this->travelTo('2027-01-04 10:00');
        $user = User::factory()->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $mine = Exercise::create(['user_id' => $user->id, 'muscle_group_id' => $group->id, 'name' => 'sentadilla']);

        $this->activate($user)->assertCreated();

        $this->assertSame(0, Exercise::where('user_id', $user->id)->where('name', 'Sentadilla')->where('id', '!=', $mine->id)->count());
        $this->assertSame($mine->id, ExerciseMax::where('user_id', $user->id)->where('one_rm', 145)->value('exercise_id'));
    }

    public function test_la_fecha_de_inicio_debe_ser_un_lunes_y_no_pasado(): void
    {
        $this->travelTo('2027-01-06 10:00');
        $user = User::factory()->create();

        $this->activate($user, '2027-01-12')->assertStatus(422)->assertJsonValidationErrors('start_date');
        $this->activate($user, '2026-12-28')->assertStatus(422)->assertJsonValidationErrors('start_date');
        $this->activate($user, '2027-01-04')->assertCreated(); // lunes de la semana en curso: vale
    }

    public function test_no_se_pueden_tener_dos_planes_activos(): void
    {
        $this->travelTo('2027-01-04 10:00');
        $user = User::factory()->create();

        $this->activate($user)->assertCreated();
        $this->activate($user)->assertStatus(409);
        $this->assertSame(1, UserProgram::where('user_id', $user->id)->count());
    }

    public function test_el_plan_de_un_usuario_no_lo_ve_otro(): void
    {
        $this->travelTo('2027-01-04 10:00');
        [$ana, $beto] = User::factory()->count(2)->create();
        $this->activate($ana)->assertCreated();

        $this->actingAs($beto)->getJson('/api/program')->assertOk()->assertExactJson(['program' => null]);
    }
}
```

- [ ] **Step 3: Correrlo y ver que falla**

Run: `php artisan test --filter=ProgramActivationTest`
Expected: FAIL, 404 en `POST /api/program`.

- [ ] **Step 4: `ProgramService` (núcleo)**

`backend/app/Services/Periodization/ProgramService.php`:

```php
<?php
namespace App\Services\Periodization;

use App\Models\Exercise;
use App\Models\ExerciseMax;
use App\Models\MuscleGroup;
use App\Models\ProgramTemplate;
use App\Models\TemplateItem;
use App\Models\User;
use App\Models\UserProgram;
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
}
```

- [ ] **Step 5: `ProgramController` (show y store)**

`backend/app/Http/Controllers/Api/ProgramController.php`:

```php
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
```

- [ ] **Step 6: Rutas**

En `backend/routes/api.php`, agregar los `use` y, dentro del grupo `auth:sanctum` debajo de `stats`:

```php
use App\Http\Controllers\Api\ProgramController;
```

```php
    // Periodización (módulo opcional: sin plan activo nada de lo anterior cambia)
    Route::get('program', [ProgramController::class, 'show']);
    Route::post('program', [ProgramController::class, 'store']);
```

- [ ] **Step 7: Correr el test**

Run: `php artisan test --filter=ProgramActivationTest`
Expected: PASS (5 tests).

- [ ] **Step 8: Commit**

```bash
git add backend/app/Services/Periodization/ProgramService.php backend/app/Http/Controllers/Api/ProgramController.php backend/routes/api.php backend/tests/Feature/Program/ProgramTestHelpers.php backend/tests/Feature/Program/ProgramActivationTest.php
git commit -m "feat(periodizacion): activar un plan con sus 1RM"
```

---

### Task 7: Sesión sugerida y semanas (`today`, `weeks/{n}`)

**Files:**
- Modify: `backend/app/Services/Periodization/ProgramService.php`, `backend/app/Http/Controllers/Api/ProgramController.php`, `backend/routes/api.php`
- Test: `backend/tests/Feature/Program/ProgramTodayTest.php`

- [ ] **Step 1: Escribir el test que falla**

```php
<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramTodayTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-04 08:00');
        $this->user = User::factory()->create();
        $this->activate($this->user)->assertCreated();
    }

    private function today(string $date): array
    {
        return $this->actingAs($this->user)->getJson("/api/program/today?date=$date")->assertOk()->json();
    }

    private function item(array $today, string $name): array
    {
        return collect($today['items'])->firstWhere('exercise_name', $name);
    }

    public function test_lunes_de_la_semana_1_sugiere_upper_a_con_sus_kg(): void
    {
        $t = $this->today('2027-01-04');
        $this->assertSame(['session', 'Upper A', 1, 1], [$t['status'], $t['day']['name'], $t['position']['block'], $t['position']['week_in_block']]);

        $bench = $this->item($t, 'Press banca'); // 112 × 75 % = 84 → 85
        $this->assertSame([4, 5, 75.0, 85.0, 2, 3], [$bench['sets'], $bench['reps_max'], $bench['target_pct'], $bench['target_weight'], $bench['rir_min'], $bench['rir_max']]);
        $this->assertSame($this->exerciseId($this->user, 'Press banca'), $bench['exercise_id']);
    }

    public function test_martes_lower_a_con_sentadilla_y_contactos(): void
    {
        $t = $this->today('2027-01-05');
        $this->assertSame(105.0, $this->item($t, 'Sentadilla')['target_weight']); // 145 × 72 %
        $this->assertSame(39, collect($t['items'])->sum('contacts'));
    }

    public function test_domingo_descanso_y_semana_13_transicion(): void
    {
        $this->assertSame('rest', $this->today('2027-01-10')['status']);
        $this->assertSame('transition', $this->today('2027-03-29')['status']);
    }

    public function test_semana_de_descarga(): void
    {
        $bench = $this->item($this->today('2027-01-25'), 'Press banca');
        $this->assertSame([2, 75.0, 85.0], [$bench['sets'], $bench['target_pct'], $bench['target_weight']]);

        $friday = $this->today('2027-01-29');
        $this->assertNull($this->item($friday, 'HIIT en bici'));
        $this->assertNotNull($this->item($friday, 'Básquet'));
        $this->assertNotNull($this->item($this->today('2027-01-28'), 'Zona 2 en bici'));
    }

    public function test_el_1rm_nuevo_se_usa_recien_en_el_macrociclo_siguiente(): void
    {
        $this->travelTo('2027-01-12 08:00');
        $this->actingAs($this->user)->postJson('/api/exercise-maxes', [
            'exercise_id' => $this->exerciseId($this->user, 'Sentadilla'), 'one_rm' => 160, 'measured_on' => '2027-01-12',
        ])->assertCreated();

        $this->assertSame(112.5, $this->item($this->today('2027-01-12'), 'Sentadilla')['target_weight']); // 145 × 77 %
        $this->assertSame(115.0, $this->item($this->today('2027-04-06'), 'Sentadilla')['target_weight']); // 160 × 72 %
    }

    public function test_sin_1rm_se_estima_con_epley_desde_el_historial(): void
    {
        $this->travelTo('2027-01-04 08:00');
        $other = User::factory()->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $squat = Exercise::create(['user_id' => $other->id, 'muscle_group_id' => $group->id, 'name' => 'Sentadilla']);
        $w = $other->workouts()->create(['date' => '2027-01-02']);
        $w->sets()->create(['exercise_id' => $squat->id, 'set_number' => 1, 'reps' => 5, 'weight' => 100]); // e1RM 116,7

        $this->activate($other, '2027-01-04', [['exercise_name' => 'Press banca', 'one_rm' => 100]])->assertCreated();
        $t = $this->actingAs($other)->getJson('/api/program/today?date=2027-01-05')->json();

        $this->assertSame(85.0, $this->item($t, 'Sentadilla')['target_weight']); // 116,7 × 72 % = 84 → 85
    }

    public function test_la_semana_completa(): void
    {
        $w = $this->actingAs($this->user)->getJson('/api/program/weeks/1')->assertOk()->json();
        $this->assertSame(['2027-01-04', 7], [$w['monday'], count($w['days'])]);
        $this->assertSame('2027-01-09', $w['days'][5]['date']);
        $this->actingAs($this->user)->getJson('/api/program/weeks/53')->assertNotFound();
    }

    public function test_sin_plan_today_responde_off(): void
    {
        $nobody = User::factory()->create();
        $this->actingAs($nobody)->getJson('/api/program/today')->assertOk()->assertExactJson(['status' => 'off']);
    }
}
```

- [ ] **Step 2: Correrlo y ver que falla**

Run: `php artisan test --filter=ProgramTodayTest`
Expected: FAIL, 404 en `/api/program/today` (la ruta `exercise-maxes` se agrega en la tarea 9; hasta entonces `test_el_1rm_nuevo…` falla con 404 y se vuelve a correr en la tarea 9).

- [ ] **Step 3: Agregar a `ProgramService`**

Agregar `use App\Models\TemplateDay;` y `use App\Models\Workout;`, y estos métodos dentro de la clase:

```php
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
```

- [ ] **Step 4: Agregar a `ProgramController`**

```php
    public function today(Request $request)
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = isset($data['date']) ? CarbonImmutable::parse($data['date']) : $this->today();
        return $this->programs->today($request->user(), $date);
    }

    public function week(Request $request, int $week)
    {
        return $this->programs->week($this->mine($request), $week, $this->today());
    }
```

Y en `routes/api.php`, junto a las otras rutas de `program`:

```php
    Route::get('program/today', [ProgramController::class, 'today']);
    Route::get('program/weeks/{week}', [ProgramController::class, 'week'])->whereNumber('week');
```

- [ ] **Step 5: Correr el test**

Run: `php artisan test --filter=ProgramTodayTest`
Expected: PASS salvo `test_el_1rm_nuevo_se_usa_recien_en_el_macrociclo_siguiente` (necesita la ruta de la tarea 9).

- [ ] **Step 6: Commit**

```bash
git add backend/app/Services/Periodization/ProgramService.php backend/app/Http/Controllers/Api/ProgramController.php backend/routes/api.php backend/tests/Feature/Program/ProgramTodayTest.php
git commit -m "feat(periodizacion): sesión sugerida del día y semana del plan"
```

---

### Task 8: Pausar, retomar, saltar bloque, mover, reiniciar y desactivar

**Files:**
- Modify: `backend/app/Services/Periodization/ProgramService.php`, `backend/app/Http/Controllers/Api/ProgramController.php`, `backend/routes/api.php`
- Test: `backend/tests/Feature/Program/ProgramLifecycleTest.php`

- [ ] **Step 1: Escribir el test que falla**

```php
<?php

namespace Tests\Feature\Program;

use App\Models\User;
use App\Models\UserProgram;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramLifecycleTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-04 08:00');
        $this->user = User::factory()->create();
        $this->activate($this->user)->assertCreated();
    }

    private function weekOn(string $date): ?int
    {
        $this->travelTo("$date 08:00");
        return $this->actingAs($this->user)->getJson('/api/program/today')->json('position.plan_week');
    }

    private function post(string $action, array $data = [])
    {
        return $this->actingAs($this->user)->postJson("/api/program/$action", $data);
    }

    public function test_pausar_y_retomar_desde_la_semana_en_que_quedo(): void
    {
        $this->travelTo('2027-01-20 08:00');
        $this->post('pause')->assertOk()->assertJsonPath('program.status', 'paused');
        $this->post('pause')->assertStatus(422);

        $this->travelTo('2027-02-01 08:00');
        $this->actingAs($this->user)->getJson('/api/program/today')->assertJsonPath('status', 'paused');

        $this->travelTo('2027-02-10 08:00');
        $this->post('resume')->assertOk()->assertJsonPath('program.status', 'active');
        $this->assertSame(3, $this->weekOn('2027-02-10'));
        $this->assertSame(4, $this->weekOn('2027-02-15'));
    }

    public function test_saltar_al_siguiente_bloque(): void
    {
        $this->travelTo('2027-01-13 08:00');
        $this->post('skip-block')->assertOk();
        $this->assertSame(5, $this->weekOn('2027-01-13'));
    }

    public function test_desde_el_bloque_3_se_salta_al_test_y_no_mas_alla(): void
    {
        $this->travelTo('2027-03-01 08:00'); // semana 9
        $this->post('skip-block')->assertOk();
        $this->assertSame(12, $this->weekOn('2027-03-01'));
        $this->post('skip-block')->assertStatus(422);
    }

    public function test_mover_el_macrociclo_2_mas_tarde(): void
    {
        $this->travelTo('2027-01-06 08:00');
        $this->post('move', ['macro' => 2, 'start_date' => '2027-04-19'])->assertOk();

        $this->travelTo('2027-04-12 08:00');
        $this->actingAs($this->user)->getJson('/api/program/today')->assertJsonPath('status', 'transition');
        $this->assertSame(14, $this->weekOn('2027-04-19'));
    }

    public function test_mover_el_macrociclo_1_antes_de_empezar_cambia_la_fecha_de_inicio(): void
    {
        $this->travelTo('2026-12-30 08:00');
        $other = User::factory()->create();
        $this->activate($other, '2027-01-04')->assertCreated();

        $this->actingAs($other)->postJson('/api/program/move', ['macro' => 1, 'start_date' => '2027-01-11'])
            ->assertOk()->assertJsonPath('program.start_date', '2027-01-11');
    }

    public function test_no_se_mueve_un_macrociclo_que_ya_empezo(): void
    {
        $this->travelTo('2027-01-06 08:00');
        $this->post('move', ['macro' => 1, 'start_date' => '2027-01-18'])->assertStatus(422);
    }

    public function test_reiniciar_empieza_desde_la_semana_1_este_lunes(): void
    {
        $this->travelTo('2027-01-20 08:00');
        $this->post('restart')->assertOk()->assertJsonPath('program.start_date', '2027-01-18');

        $this->assertSame(['finished', 'active'], UserProgram::where('user_id', $this->user->id)->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, $this->weekOn('2027-01-20'));
    }

    public function test_desactivar_conserva_las_sesiones_y_solo_quita_el_vinculo(): void
    {
        $program = UserProgram::where('user_id', $this->user->id)->first();
        $w = $this->user->workouts()->create(['date' => '2027-01-04', 'user_program_id' => $program->id, 'program_week' => 1]);
        $w->sets()->create(['exercise_id' => $this->exerciseId($this->user, 'Press banca'), 'set_number' => 1, 'reps' => 5, 'weight' => 85]);

        $this->actingAs($this->user)->deleteJson('/api/program')->assertNoContent();

        $w->refresh();
        $this->assertNull($w->user_program_id);
        $this->assertSame(1, $w->sets()->count());
        $this->assertSame('deactivated', $program->fresh()->status);
        $this->actingAs($this->user)->getJson('/api/program')->assertExactJson(['program' => null]);
        $this->actingAs($this->user)->getJson('/api/program/today')->assertExactJson(['status' => 'off']);
        $this->activate($this->user, '2027-01-11')->assertCreated(); // se puede activar otro
    }

    public function test_sin_plan_las_acciones_responden_404(): void
    {
        $nobody = User::factory()->create();
        $this->actingAs($nobody)->postJson('/api/program/pause')->assertNotFound();
        $this->actingAs($nobody)->deleteJson('/api/program')->assertNotFound();
    }
}
```

- [ ] **Step 2: Correrlo y ver que falla**

Run: `php artisan test --filter=ProgramLifecycleTest`
Expected: FAIL, 404/405 en `/api/program/pause`.

- [ ] **Step 3: Agregar a `ProgramService`**

```php
    private function activeWeek(UserProgram $p, CarbonImmutable $today): int
    {
        abort_unless($p->status === 'active', 422, 'El plan no está activo.');
        $at = $this->calendar($p)->weekAt($today);
        abort_unless($at['status'] === 'active', 422, 'El plan aún no empezó o ya terminó.');
        return $at['plan_week'];
    }

    public function pause(UserProgram $p, CarbonImmutable $today): void
    {
        $week = $this->activeWeek($p, $today);
        DB::transaction(function () use ($p, $week, $today) {
            $p->adjustments()->create(['type' => 'pause', 'plan_week' => $week, 'effective_date' => $today->format('Y-m-d')]);
            $p->update(['status' => 'paused', 'paused_at' => $today->format('Y-m-d')]);
        });
    }

    /** Retoma la semana pausada desde el lunes de la semana actual. */
    public function resume(UserProgram $p, CarbonImmutable $today): void
    {
        abort_unless($p->status === 'paused', 422, 'El plan no está en pausa.');
        $pause = $p->adjustments()->where('type', 'pause')->latest('id')->firstOrFail();
        $monday = PlanCalendar::monday($today);
        $shift = $this->calendar($p)->shiftToMake($monday, $pause->plan_week);

        DB::transaction(function () use ($p, $pause, $monday, $shift) {
            $p->adjustments()->create([
                'type' => 'resume', 'plan_week' => $pause->plan_week,
                'effective_date' => $monday->format('Y-m-d'), 'shift_weeks' => $shift,
            ]);
            $p->update(['status' => 'active', 'paused_at' => null]);
        });
    }

    public function skipBlock(UserProgram $p, CarbonImmutable $today): void
    {
        $shape = $this->shape($p->template);
        $target = PlanPosition::skipTarget(PlanPosition::at($this->activeWeek($p, $today), $shape), $shape);
        abort_if($target === null, 422, 'Desde esta semana no hay bloque al que saltar.');

        $monday = PlanCalendar::monday($today);
        $p->adjustments()->create([
            'type' => 'skip_block', 'plan_week' => $target, 'effective_date' => $monday->format('Y-m-d'),
            'shift_weeks' => $this->calendar($p)->shiftToMake($monday, $target),
        ]);
    }

    /** Cambia el lunes de inicio de un macrociclo que aún no empezó (y corre los siguientes). */
    public function moveMacro(UserProgram $p, int $macro, CarbonImmutable $newStart, CarbonImmutable $today): void
    {
        abort_unless($p->status === 'active', 422, 'El plan no está activo.');
        $shape = $this->shape($p->template);
        abort_unless($macro >= 1 && $macro <= $shape['macro_count'], 422, 'Ese macrociclo no existe.');
        $todayMonday = PlanCalendar::monday($today);
        abort_unless($newStart->gt($todayMonday), 422, 'La nueva fecha debe ser un lunes futuro.');

        $cal = $this->calendar($p);
        if ($macro === 1) {
            abort_unless($cal->weekAt($today)['status'] === 'not_started' && $p->adjustments()->doesntExist(),
                422, 'El primer macrociclo ya empezó.');
            $p->update(['start_date' => $newStart->format('Y-m-d')]);
            return;
        }

        $first = PlanPosition::firstWeekOfMacro($macro, $shape);
        $old = $cal->mondayOfWeek($first);
        abort_unless($old && $old->gt($todayMonday), 422, 'Solo se pueden mover macrociclos que aún no empezaron.');
        if ($newStart->lt($old)) {
            $before = $cal->weekAt($newStart);
            abort_unless($before['status'] === 'active' && $before['plan_week'] >= $first - 1,
                422, 'No se puede adelantar el macrociclo antes de que termine el anterior.');
        }

        $p->adjustments()->create([
            'type' => 'move', 'plan_week' => $first, 'effective_date' => $newStart->format('Y-m-d'),
            'shift_weeks' => $cal->shiftToMake($newStart, $first),
            'meta' => $newStart->gt($old) ? ['gap_from' => $old->format('Y-m-d')] : null,
        ]);
    }

    /** El plan actual queda terminado (con sus vínculos) y empieza uno nuevo este lunes. */
    public function restart(UserProgram $p, CarbonImmutable $today): UserProgram
    {
        return DB::transaction(function () use ($p, $today) {
            $p->update(['status' => 'finished', 'finished_at' => now()]);
            return UserProgram::create([
                'user_id' => $p->user_id, 'program_template_id' => $p->program_template_id,
                'start_date' => PlanCalendar::monday($today)->format('Y-m-d'), 'status' => 'active',
            ]);
        });
    }

    /** Las sesiones se conservan: solo pierden el vínculo con el plan. */
    public function deactivate(UserProgram $p): void
    {
        DB::transaction(function () use ($p) {
            Workout::where('user_program_id', $p->id)->update(['user_program_id' => null]);
            $p->update(['status' => 'deactivated', 'finished_at' => now()]);
        });
    }
```

- [ ] **Step 4: Agregar a `ProgramController`**

```php
    public function pause(Request $request)
    {
        $p = $this->mine($request);
        $this->programs->pause($p, $this->today());
        return $this->respond($p);
    }

    public function resume(Request $request)
    {
        $p = $this->mine($request);
        $this->programs->resume($p, $this->today());
        return $this->respond($p);
    }

    public function skipBlock(Request $request)
    {
        $p = $this->mine($request);
        $this->programs->skipBlock($p, $this->today());
        return $this->respond($p);
    }

    public function move(Request $request)
    {
        $data = $request->validate([
            'macro'      => 'required|integer|min:1',
            'start_date' => 'required|date_format:Y-m-d',
        ]);
        $p = $this->mine($request);
        $this->programs->moveMacro($p, (int) $data['macro'], $this->mondayOrFail($data['start_date']), $this->today());
        return $this->respond($p);
    }

    public function restart(Request $request)
    {
        $new = $this->programs->restart($this->mine($request), $this->today());
        return $this->respond($new);
    }

    public function destroy(Request $request)
    {
        $this->programs->deactivate($this->mine($request));
        return response()->noContent();
    }
```

Y en `routes/api.php`:

```php
    Route::delete('program', [ProgramController::class, 'destroy']);
    Route::post('program/pause', [ProgramController::class, 'pause']);
    Route::post('program/resume', [ProgramController::class, 'resume']);
    Route::post('program/skip-block', [ProgramController::class, 'skipBlock']);
    Route::post('program/move', [ProgramController::class, 'move']);
    Route::post('program/restart', [ProgramController::class, 'restart']);
```

- [ ] **Step 5: Correr el test**

Run: `php artisan test --filter=ProgramLifecycleTest`
Expected: PASS (9 tests).

- [ ] **Step 6: Commit**

```bash
git add backend/app/Services/Periodization/ProgramService.php backend/app/Http/Controllers/Api/ProgramController.php backend/routes/api.php backend/tests/Feature/Program/ProgramLifecycleTest.php
git commit -m "feat(periodizacion): pausar, retomar, saltar bloque, mover, reiniciar y desactivar"
```

---

### Task 9: Biblioteca de plantillas y 1RM

**Files:**
- Create: `backend/app/Http/Controllers/Api/ProgramTemplateController.php`, `backend/app/Http/Controllers/Api/ExerciseMaxController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Program/ProgramTemplateApiTest.php`

- [ ] **Step 1: Escribir el test que falla**

```php
<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramTemplateApiTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    public function test_la_biblioteca_lista_la_plantilla(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/program-templates')->assertOk()
            ->assertJsonPath('0.slug', 'hibrida-anual')
            ->assertJsonPath('0.training_days_count', 6)
            ->assertJsonPath('0.total_weeks', 52);
    }

    public function test_el_detalle_trae_bloques_dias_items_y_por_que(): void
    {
        $user = User::factory()->create();
        $r = $this->actingAs($user)->getJson('/api/program-templates/' . $this->templateId())->assertOk();

        $this->assertCount(3, $r->json('blocks'));
        $this->assertCount(7, $r->json('days'));
        $this->assertNotEmpty($r->json('days.0.items'));
        $this->assertStringContainsString('Issurin', $r->json('rationale'));
    }

    public function test_maxes_para_activar_sugiere_epley_desde_el_historial(): void
    {
        $user = User::factory()->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $squat = Exercise::create(['user_id' => $user->id, 'muscle_group_id' => $group->id, 'name' => 'Sentadilla']);
        $user->workouts()->create(['date' => '2027-01-02'])
            ->sets()->create(['exercise_id' => $squat->id, 'set_number' => 1, 'reps' => 5, 'weight' => 100]);

        $rows = collect($this->actingAs($user)->getJson('/api/exercise-maxes?template_id=' . $this->templateId())->assertOk()->json());

        $this->assertEqualsCanonicalizing(
            ['Press banca', 'Sentadilla', 'Hang power clean', 'Peso muerto rumano', 'Hip thrust'],
            $rows->pluck('exercise_name')->all(),
        );
        $this->assertSame(116.7, $rows->firstWhere('exercise_name', 'Sentadilla')['epley']);
        $this->assertNull($rows->firstWhere('exercise_name', 'Sentadilla')['one_rm']);
    }

    public function test_registrar_un_1rm_manual_solo_con_ejercicio_propio(): void
    {
        [$ana, $beto] = User::factory()->count(2)->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Piernas', 'user_id' => null]);
        $squat = Exercise::create(['user_id' => $ana->id, 'muscle_group_id' => $group->id, 'name' => 'Sentadilla']);

        $this->actingAs($ana)->postJson('/api/exercise-maxes', ['exercise_id' => $squat->id, 'one_rm' => 150])
            ->assertCreated()->assertJsonPath('source', 'manual');
        $this->actingAs($beto)->postJson('/api/exercise-maxes', ['exercise_id' => $squat->id, 'one_rm' => 150])
            ->assertStatus(422);
    }
}
```

- [ ] **Step 2: Correrlo y ver que falla**

Run: `php artisan test --filter=ProgramTemplateApiTest`
Expected: FAIL, 404 en `/api/program-templates`.

- [ ] **Step 3: Controladores**

`backend/app/Http/Controllers/Api/ProgramTemplateController.php`:

```php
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
```

`backend/app/Http/Controllers/Api/ExerciseMaxController.php`:

```php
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
            'measured_on' => $data['measured_on'] ?? now()->format('Y-m-d'),
        ]);
        return response()->json($max, 201);
    }
}
```

- [ ] **Step 4: Rutas**

```php
use App\Http\Controllers\Api\ExerciseMaxController;
use App\Http\Controllers\Api\ProgramTemplateController;
```

```php
    Route::get('program-templates', [ProgramTemplateController::class, 'index']);
    Route::get('program-templates/{template}', [ProgramTemplateController::class, 'show']);
    Route::get('exercise-maxes', [ExerciseMaxController::class, 'index']);
    Route::post('exercise-maxes', [ExerciseMaxController::class, 'store']);
```

- [ ] **Step 5: Correr los tests (incluye el pendiente de la tarea 7)**

Run: `php artisan test --filter="ProgramTemplateApiTest|ProgramTodayTest"`
Expected: PASS (4 + 8 tests).

- [ ] **Step 6: Commit**

```bash
git add backend/app/Http/Controllers/Api/ProgramTemplateController.php backend/app/Http/Controllers/Api/ExerciseMaxController.php backend/routes/api.php backend/tests/Feature/Program/ProgramTemplateApiTest.php
git commit -m "feat(periodizacion): biblioteca de plantillas y registro de 1RM"
```

---

### Task 10: Sesiones vinculadas, de actividad y con RIR (`WorkoutController`)

**Files:**
- Modify: `backend/app/Http/Controllers/Api/WorkoutController.php`
- Test: `backend/tests/Feature/Program/ProgramWorkoutLinkTest.php`

- [ ] **Step 1: Escribir el test que falla**

```php
<?php

namespace Tests\Feature\Program;

use App\Models\TemplateItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramWorkoutLinkTest extends TestCase
{
    use RefreshDatabase, ProgramTestHelpers;

    private User $user;
    private array $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-04 08:00');
        $this->user = User::factory()->create();
        $this->activate($this->user)->assertCreated();
        $this->today = $this->actingAs($this->user)->getJson('/api/program/today')->json();
    }

    private function bench(): array
    {
        return collect($this->today['items'])->firstWhere('exercise_name', 'Press banca');
    }

    private function payload(array $over = []): array
    {
        $b = $this->bench();
        return array_merge([
            'date' => '2027-01-04',
            'user_program_id' => $this->today['program_id'],
            'program_week' => 1,
            'template_day_id' => $this->today['day']['id'],
            'sets' => [[
                'exercise_id' => $b['exercise_id'], 'template_item_id' => $b['template_item_id'],
                'reps' => 5, 'weight' => 85, 'rir' => 2, 'target_weight' => 999,
            ]],
        ], $over);
    }

    public function test_guarda_la_sesion_vinculada_con_objetivos_calculados_por_el_servidor(): void
    {
        $r = $this->actingAs($this->user)->postJson('/api/workouts', $this->payload())->assertCreated();

        $r->assertJsonPath('user_program_id', $this->today['program_id'])
          ->assertJsonPath('program_week', 1)
          ->assertJsonPath('sets.0.rir', 2)
          ->assertJsonPath('sets.0.target_reps', 5)
          ->assertJsonPath('sets.0.target_weight', 85.0) // no el 999 del cliente
          ->assertJsonPath('sets.0.target_rir', 2)
          ->assertJsonPath('sets.0.target_pct', 75.0);

        $this->actingAs($this->user)->getJson('/api/program/today')->assertJsonPath('workout_id', $r->json('id'));
    }

    public function test_no_se_puede_vincular_al_plan_de_otro_usuario(): void
    {
        $other = User::factory()->create();
        $b = $this->bench();
        $this->actingAs($other)->postJson('/api/workouts', $this->payload([
            'sets' => [['exercise_id' => $b['exercise_id'], 'reps' => 5, 'weight' => 85]],
        ]))->assertStatus(422);
    }

    public function test_un_item_de_otro_dia_es_rechazado(): void
    {
        $squatItem = TemplateItem::where('exercise_name', 'Sentadilla')->value('id');
        $b = $this->bench();
        $this->actingAs($this->user)->postJson('/api/workouts', $this->payload([
            'sets' => [['exercise_id' => $b['exercise_id'], 'template_item_id' => $squatItem, 'reps' => 5, 'weight' => 85]],
        ]))->assertStatus(422)->assertJsonValidationErrors('sets');
    }

    public function test_sesion_de_actividad_sin_series_pero_con_duracion(): void
    {
        $this->actingAs($this->user)->postJson('/api/workouts', ['type' => 'activity', 'date' => '2027-01-07', 'duration_minutes' => 30])
            ->assertCreated()->assertJsonPath('type', 'activity')->assertJsonCount(0, 'sets');

        $this->actingAs($this->user)->postJson('/api/workouts', ['type' => 'activity', 'date' => '2027-01-07'])
            ->assertStatus(422)->assertJsonValidationErrors('duration_minutes');
    }

    public function test_editar_sin_campos_del_plan_conserva_el_vinculo(): void
    {
        $id = $this->actingAs($this->user)->postJson('/api/workouts', $this->payload())->json('id');
        $b = $this->bench();

        $this->actingAs($this->user)->putJson("/api/workouts/$id", [
            'date' => '2027-01-04', 'name' => 'Editada',
            'sets' => [['exercise_id' => $b['exercise_id'], 'template_item_id' => $b['template_item_id'], 'reps' => 6, 'weight' => 85, 'rir' => 1]],
        ])->assertOk()
          ->assertJsonPath('user_program_id', $this->today['program_id'])
          ->assertJsonPath('sets.0.target_weight', 85.0);
    }

    public function test_sin_plan_vinculado_el_item_se_ignora(): void
    {
        $b = $this->bench();
        $this->actingAs($this->user)->postJson('/api/workouts', [
            'date' => '2027-01-04',
            'sets' => [['exercise_id' => $b['exercise_id'], 'template_item_id' => $b['template_item_id'], 'reps' => 5, 'weight' => 85]],
        ])->assertCreated()->assertJsonPath('sets.0.template_item_id', null)->assertJsonPath('sets.0.target_weight', null);
    }
}
```

- [ ] **Step 2: Correrlo y ver que falla**

Run: `php artisan test --filter=ProgramWorkoutLinkTest`
Expected: FAIL (`user_program_id` null en la respuesta; actividad sin series da 422 por `sets`).

- [ ] **Step 3: Reescribir `WorkoutController`**

Reemplazar `backend/app/Http/Controllers/Api/WorkoutController.php` completo (index, show, destroy y authorizeOwner quedan iguales):

```php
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
        $data = $this->validateData($request);
        $link = $this->resolveLink($request, $data, null);

        $workout = DB::transaction(function () use ($request, $data, $link) {
            $workout = $request->user()->workouts()->create($this->attributes($data, $link, null));
            $this->syncSets($workout, $data['sets'] ?? [], $link);
            return $workout;
        });

        return $workout->load('sets.exercise.muscleGroup');
    }

    public function update(Request $request, Workout $workout)
    {
        $this->authorizeOwner($request, $workout);
        $data = $this->validateData($request);
        $link = $this->resolveLink($request, $data, $workout);

        DB::transaction(function () use ($workout, $data, $link) {
            $workout->update($this->attributes($data, $link, $workout));
            $workout->sets()->delete();
            $this->syncSets($workout, $data['sets'] ?? [], $link);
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

    private function validateData(Request $request): array
    {
        // Las sesiones de actividad (básquet, zona 2...) no llevan series pero sí duración.
        $isActivity = $request->input('type') === 'activity';

        return $request->validate([
            'type'                  => 'nullable|in:strength,activity',
            'name'                  => 'nullable|string|max:120',
            'date'                  => 'required|date',
            'started_at'            => 'nullable|date',
            'ended_at'              => 'nullable|date|after_or_equal:started_at',
            'duration_minutes'      => ['nullable', 'required_if:type,activity', 'integer', 'min:0', 'max:1440'],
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
     * @return array{program:UserProgram,week:int,day:TemplateDay,targets:array}|null
     */
    private function resolveLink(Request $request, array $data, ?Workout $existing): ?array
    {
        $hasKey = array_key_exists('user_program_id', $data);
        $programId = $hasKey ? $data['user_program_id'] : $existing?->user_program_id;
        if (!$programId) {
            return null;
        }
        $week = $hasKey ? ($data['program_week'] ?? null) : $existing->program_week;
        $dayId = $hasKey ? ($data['template_day_id'] ?? null) : $existing->template_day_id;

        $program = UserProgram::where('user_id', $request->user()->id)->find($programId);
        $day = $program ? TemplateDay::where('program_template_id', $program->program_template_id)->find($dayId) : null;
        $total = $program ? PlanPosition::totalWeeks($this->programs->shape($program->template)) : 0;
        if (!$program || !$day || !$week || $week > $total) {
            throw ValidationException::withMessages(['user_program_id' => 'El vínculo con el plan no es válido.']);
        }

        $targets = $this->programs->targetsFor($program, (int) $week, $day, CarbonImmutable::parse($data['date']), $existing?->id);
        foreach ($data['sets'] ?? [] as $set) {
            $itemId = $set['template_item_id'] ?? null;
            if ($itemId && !array_key_exists($itemId, $targets)) {
                throw ValidationException::withMessages(['sets' => 'Hay ejercicios que no son de esta sesión del plan.']);
            }
        }
        return ['program' => $program, 'week' => (int) $week, 'day' => $day, 'targets' => $targets];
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
            'user_program_id'  => $link['program']->id ?? null,
            'program_week'     => $link['week'] ?? null,
            'template_day_id'  => $link['day']->id ?? null,
        ];
    }

    private function syncSets(Workout $workout, array $sets, ?array $link): void
    {
        foreach ($sets as $i => $set) {
            $itemId = $set['template_item_id'] ?? null;
            $target = ($link && $itemId) ? $link['targets'][$itemId] : null;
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
```

- [ ] **Step 4: Correr el test y la suite completa**

Run: `php artisan test`
Expected: PASS (todo, incluidos los 10 tests originales).

- [ ] **Step 5: Commit**

```bash
git add backend/app/Http/Controllers/Api/WorkoutController.php backend/tests/Feature/Program/ProgramWorkoutLinkTest.php
git commit -m "feat(periodizacion): sesiones vinculadas al plan, de actividad y con RIR"
```

---

### Task 11: Tests de no regresión con el módulo apagado

**Files:**
- Test: `backend/tests/Feature/Program/ProgramModuleOffTest.php`

- [ ] **Step 1: Escribir los tests**

```php
<?php

namespace Tests\Feature\Program;

use App\Models\Exercise;
use App\Models\MuscleGroup;
use App\Models\User;
use App\Models\UserProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Con el módulo apagado (ningún plan activado) la app se comporta como antes:
 * mismos pedidos, mismas respuestas y ningún dato nuevo creado.
 */
class ProgramModuleOffTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Exercise $press;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $group = MuscleGroup::firstOrCreate(['name' => 'Pecho', 'user_id' => null]);
        $this->press = Exercise::create(['user_id' => $this->user->id, 'muscle_group_id' => $group->id, 'name' => 'Press']);
    }

    private function legacyPayload(array $over = []): array
    {
        return array_merge([
            'name' => 'Pecho', 'date' => '2026-12-14', 'notes' => 'ok',
            'sets' => [
                ['exercise_id' => $this->press->id, 'reps' => 8, 'weight' => 60],
                ['exercise_id' => $this->press->id, 'reps' => 6, 'weight' => 65],
            ],
        ], $over);
    }

    public function test_crear_editar_ver_listar_y_borrar_sesiones_como_siempre(): void
    {
        $r = $this->actingAs($this->user)->postJson('/api/workouts', $this->legacyPayload())->assertSuccessful()
            ->assertJsonPath('name', 'Pecho')
            ->assertJsonPath('date', '2026-12-14')
            ->assertJsonPath('type', 'strength')
            ->assertJsonPath('user_program_id', null)
            ->assertJsonCount(2, 'sets')
            ->assertJsonPath('sets.0.set_number', 1)
            ->assertJsonPath('sets.0.volume', 480.0)
            ->assertJsonPath('sets.1.weight', 65.0)
            ->assertJsonPath('sets.0.rir', null)
            ->assertJsonPath('sets.0.target_weight', null);
        $id = $r->json('id');

        $this->actingAs($this->user)->putJson("/api/workouts/$id", $this->legacyPayload(['name' => 'Editada']))
            ->assertOk()->assertJsonPath('name', 'Editada')->assertJsonCount(2, 'sets');
        $this->actingAs($this->user)->getJson("/api/workouts/$id")->assertOk()->assertJsonPath('sets.0.exercise.name', 'Press');
        $this->actingAs($this->user)->getJson('/api/workouts')->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($this->user)->deleteJson("/api/workouts/$id")->assertNoContent();
    }

    public function test_una_sesion_de_fuerza_sigue_exigiendo_series(): void
    {
        $this->actingAs($this->user)->postJson('/api/workouts', ['date' => '2026-12-14'])
            ->assertStatus(422)->assertJsonValidationErrors('sets');
    }

    public function test_las_estadisticas_dan_lo_mismo(): void
    {
        $this->actingAs($this->user)->postJson('/api/workouts', $this->legacyPayload())->assertSuccessful();

        $this->actingAs($this->user)->getJson('/api/stats/progression?exercise_id=' . $this->press->id)->assertOk()
            ->assertJsonPath('0.max_weight', fn ($v) => (float) $v === 65.0)
            ->assertJsonPath('0.volume', fn ($v) => (float) $v === 870.0);
        $this->actingAs($this->user)->getJson('/api/stats/calendar')->assertOk()
            ->assertJsonPath('0.date', fn ($v) => str_starts_with($v, '2026-12-14'))
            ->assertJsonPath('0.total_sets', 2);
        $this->actingAs($this->user)->getJson('/api/stats/muscle-distribution')->assertOk()
            ->assertJsonPath('0.muscle_group', 'Pecho');
        // stats/weekly-volume usa DATE_FORMAT (solo MySQL): no se puede probar en SQLite.
    }

    public function test_el_modulo_responde_apagado_y_no_crea_nada(): void
    {
        $exercisesBefore = Exercise::where('user_id', $this->user->id)->count();

        $this->actingAs($this->user)->getJson('/api/program')->assertOk()->assertExactJson(['program' => null]);
        $this->actingAs($this->user)->getJson('/api/program/today')->assertOk()->assertExactJson(['status' => 'off']);
        $this->actingAs($this->user)->getJson('/api/program-templates')->assertOk();

        $this->assertSame($exercisesBefore, Exercise::where('user_id', $this->user->id)->count());
        $this->assertSame(0, UserProgram::count());
        $this->actingAs($this->user)->getJson('/api/exercises')->assertOk()->assertJsonCount($exercisesBefore);
    }
}
```

Nota: `assertJsonPath` compara con `assertSame`, por eso los decimales van como `65.0` y los valores crudos de `stats` (cuyo tipo depende del driver) se comparan con una función.

- [ ] **Step 2: Correr los tests**

Run: `php artisan test --filter=ProgramModuleOffTest`
Expected: PASS (4 tests). Un fallo aquí es una regresión real: se corrige el código, no el test.

- [ ] **Step 3: Suite completa**

Run: `php artisan test`
Expected: PASS.

- [ ] **Step 4: Commit**

```bash
git add backend/tests/Feature/Program/ProgramModuleOffTest.php
git commit -m "test(periodizacion): con el módulo apagado la app responde igual que antes"
```

---

### Task 12: Frontend — cliente de API y utilidades

**Files:**
- Modify: `frontend/src/api/client.js`
- Create: `frontend/src/utils/program.js`, `frontend/src/components/program/RichText.jsx`, `frontend/src/components/program/PrescriptionList.jsx`

- [ ] **Step 1: Cliente**

Agregar al final de `frontend/src/api/client.js`, antes de `export default`:

```js
export const ProgramTemplates = {
  list: () => axiosInstance.get('/program-templates').then(r => r.data),
  get: (id) => axiosInstance.get(`/program-templates/${id}`).then(r => r.data),
}

// Periodización opcional. current() devuelve null si no hay plan activo o en pausa.
export const Program = {
  current: () => axiosInstance.get('/program').then(r => r.data.program),
  activate: (data) => axiosInstance.post('/program', data).then(r => r.data.program),
  pause: () => axiosInstance.post('/program/pause').then(r => r.data.program),
  resume: () => axiosInstance.post('/program/resume').then(r => r.data.program),
  skipBlock: () => axiosInstance.post('/program/skip-block').then(r => r.data.program),
  move: (data) => axiosInstance.post('/program/move', data).then(r => r.data.program),
  restart: () => axiosInstance.post('/program/restart').then(r => r.data.program),
  deactivate: () => axiosInstance.delete('/program'),
  // { status: off | not_started | paused | finished | transition | rest | session, ... }
  today: (date) => axiosInstance.get('/program/today', { params: date ? { date } : {} }).then(r => r.data),
  week: (n) => axiosInstance.get(`/program/weeks/${n}`).then(r => r.data),
}

export const ExerciseMaxes = {
  list: (params) => axiosInstance.get('/exercise-maxes', { params }).then(r => r.data),
  create: (data) => axiosInstance.post('/exercise-maxes', data).then(r => r.data),
}
```

- [ ] **Step 2: Utilidades**

`frontend/src/utils/program.js`:

```js
import dayjs from 'dayjs'

const fmt = (n) => Number(n).toLocaleString('es', { maximumFractionDigits: 1 })
export const fmtKg = fmt

// Lunes de la semana de d (dayjs usa domingo = 0)
export const mondayOf = (d = dayjs()) => d.subtract((d.day() + 6) % 7, 'day').startOf('day')
// Hoy si es lunes; si no, el próximo lunes
export const nextMonday = (d = dayjs()) => (d.day() === 1 ? d.startOf('day') : d.add((8 - d.day()) % 7, 'day').startOf('day'))

export const STATUS_LABEL = {
  active: 'En curso', paused: 'En pausa', not_started: 'Aún no empieza', finished: 'Terminado',
}
export const ROLE_LABEL = { main: 'Principal', accessory: 'Accesorio', plyo: 'Pliometría', cardio: 'Cardio' }

// Ítems que se registran como series (no cardio ni actividades sin series)
export const loggable = (it) => it.sets != null && it.role !== 'cardio'

const repsLabel = (min, max) => (min === max || max == null ? `${min}` : `${min}-${max}`)
const rirLabel = (min, max) => (min == null ? null : `RIR ${repsLabel(min, max)}`)

/** Línea de una prescripción calculada (today / weeks). */
export function prescriptionLine(it) {
  const parts = []
  if (it.sets) parts.push(`${it.sets}×${repsLabel(it.reps_min, it.reps_max)}${it.per_side ? ' por lado' : ''}`)
  if (it.interval_spec) parts.push(it.interval_spec)
  if (it.duration_minutes) parts.push(`${it.duration_minutes} min`)
  if (it.target_weight != null) parts.push(`${fmt(it.target_weight)} kg`)
  if (it.target_pct != null) parts.push(`${fmt(it.target_pct)} %`)
  const rir = rirLabel(it.rir_min, it.rir_max)
  if (rir) parts.push(rir)
  if (it.contacts) parts.push(`${it.contacts} contactos`)
  return parts.join(' · ')
}

/** Línea de un ítem de plantilla (detalle de la plantilla, sin kg). */
export function templateItemLine(it) {
  const parts = []
  if (it.sets) parts.push(`${it.sets}×${repsLabel(it.reps_min, it.reps_max)}${it.per_side ? ' por lado' : ''}`)
  if (it.pct_start != null) parts.push(`${fmt(it.pct_start)}${it.pct_end != null ? `→${fmt(it.pct_end)}` : ''} %`)
  if (it.interval_spec) parts.push(it.interval_spec)
  if (it.duration_minutes) parts.push(`${it.duration_minutes} min`)
  const rir = rirLabel(it.rir_min, it.rir_max)
  if (rir) parts.push(rir)
  return parts.join(' · ')
}

/** Serie real contra su objetivo: 'hit' | 'above' | 'below' | null */
export function compareSet(s) {
  if (s.target_reps == null) return null
  const reps = Number(s.reps)
  const w = Number(s.weight)
  const tw = s.target_weight == null ? null : Number(s.target_weight)
  if (reps < s.target_reps || (tw != null && w < tw)) return 'below'
  if (reps > s.target_reps || (tw != null && w > tw)) return 'above'
  return 'hit'
}
export const COMPARE_TAG = {
  hit: { color: 'green', label: 'Cumplida' },
  above: { color: 'blue', label: 'Por encima' },
  below: { color: 'orange', label: 'Por debajo' },
}

/** "Macro 1 · Acumulación · semana 2" */
export function positionLabel(pos, blocks = []) {
  if (!pos) return ''
  if (pos.is_transition) return `Macro ${pos.macro} · transición`
  const block = blocks.find(b => b.position === pos.block)?.name ?? `Bloque ${pos.block}`
  return `Macro ${pos.macro} · ${block} · semana ${pos.week_in_block}`
}
```

- [ ] **Step 3: Texto con negritas**

`frontend/src/components/program/RichText.jsx`:

```jsx
// Párrafos separados por línea en blanco, **negrita** y *cursiva* (sin librería de markdown)
export default function RichText({ text }) {
  return (text || '').split(/\n\s*\n/).map((p, i) => (
    <p key={i} style={{ margin: '0 0 12px', lineHeight: 1.6 }}>
      {p.split(/(\*\*[^*]+\*\*)/).map((seg, j) => (seg.startsWith('**')
        ? <b key={j}>{seg.slice(2, -2)}</b>
        : seg.replace(/\*([^*]+)\*/g, '$1')))}
    </p>
  ))
}
```

- [ ] **Step 4: Lista de prescripciones**

`frontend/src/components/program/PrescriptionList.jsx`:

```jsx
import { List, Tag } from 'antd'
import { prescriptionLine, templateItemLine, ROLE_LABEL } from '../../utils/program.js'

// items: prescripciones calculadas, o ítems de plantilla con raw = true
export default function PrescriptionList({ items, raw = false }) {
  return (
    <List size="small" dataSource={items} rowKey={it => it.template_item_id ?? it.id}
      renderItem={it => (
        <List.Item style={{ paddingInline: 0 }}>
          <div style={{ width: '100%' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
              <b>
                {it.exercise_name}
                {it.note && <span style={{ opacity: 0.6, fontWeight: 400 }}> · {it.note}</span>}
              </b>
              {ROLE_LABEL[it.role] && <Tag style={{ marginInlineEnd: 0 }}>{ROLE_LABEL[it.role]}</Tag>}
            </div>
            <div style={{ opacity: 0.75, fontSize: 13 }}>{raw ? templateItemLine(it) : prescriptionLine(it)}</div>
          </div>
        </List.Item>
      )} />
  )
}
```

- [ ] **Step 5: Verificar que compila**

Run: `pnpm --dir frontend build`
Expected: build OK (los módulos nuevos aún no se importan; solo confirma que no se rompió nada).

- [ ] **Step 6: Commit**

```bash
git add frontend/src/api/client.js frontend/src/utils/program.js frontend/src/components/program
git commit -m "feat(periodizacion): cliente de API y utilidades del plan en el frontend"
```

---

### Task 13: Frontend — biblioteca, detalle y activación

**Files:**
- Create: `frontend/src/pages/ProgramLibrary.jsx`, `frontend/src/pages/ProgramTemplateDetail.jsx`, `frontend/src/components/program/ActivateModal.jsx`
- Modify: `frontend/src/App.jsx`

- [ ] **Step 1: Biblioteca**

`frontend/src/pages/ProgramLibrary.jsx`:

```jsx
import { useEffect, useState } from 'react'
import { Alert, Button, Card, Col, Row, Space, Tag } from 'antd'
import { useNavigate } from 'react-router-dom'
import { Program, ProgramTemplates } from '../api/client.js'
import { LoadingState, ErrorState } from '../components/States.jsx'

export default function ProgramLibrary() {
  const navigate = useNavigate()
  const [list, setList] = useState(null)
  const [current, setCurrent] = useState(null)
  const [error, setError] = useState(false)

  const load = () => {
    setError(false)
    Promise.all([ProgramTemplates.list(), Program.current()])
      .then(([l, c]) => { setList(l); setCurrent(c) })
      .catch(() => setError(true))
  }
  useEffect(load, [])

  if (error) return <ErrorState onRetry={load} />
  if (!list) return <LoadingState rows={2} />

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      {current && (
        <Alert type="info" showIcon message={`Tienes un plan: ${current.template.name}`}
          action={<Button size="small" onClick={() => navigate('/program')}>Ver mi plan</Button>} />
      )}
      <Row gutter={[16, 16]}>
        {list.map(t => (
          <Col xs={24} md={12} key={t.id}>
            <Card title={t.name}
              actions={[<Button key="d" type="link" onClick={() => navigate(`/programs/${t.id}`)}>Ver detalle</Button>]}>
              <p style={{ opacity: 0.75, marginTop: 0 }}>{t.description}</p>
              <Space wrap>
                <Tag>{t.total_weeks} semanas</Tag>
                <Tag>{t.macro_count} macrociclos de {t.weeks_per_macro}</Tag>
                <Tag>{t.training_days_count} días por semana</Tag>
              </Space>
            </Card>
          </Col>
        ))}
      </Row>
    </Space>
  )
}
```

- [ ] **Step 2: Modal de activación**

`frontend/src/components/program/ActivateModal.jsx`:

```jsx
import { useEffect, useState } from 'react'
import { DatePicker, Form, InputNumber, Modal, Spin, message } from 'antd'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { ExerciseMaxes, Program } from '../../api/client.js'
import { mondayOf, nextMonday } from '../../utils/program.js'

function hint(r) {
  if (r.one_rm != null) return `Último registrado: ${r.one_rm} kg (${dayjs(r.measured_on).format('DD/MM/YYYY')})`
  if (r.epley != null) return 'Estimado con Epley desde tu historial'
  return 'Sin datos: escríbelo'
}

export default function ActivateModal({ template, open, onClose }) {
  const navigate = useNavigate()
  const [form] = Form.useForm()
  const [rows, setRows] = useState(null)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    if (!open) return
    setRows(null)
    // El Form se monta cuando llegan las filas: los valores van en initialValues
    ExerciseMaxes.list({ template_id: template.id }).then(setRows)
      .catch(() => message.error('No se pudieron cargar tus 1RM'))
  }, [open])

  const submit = async (v) => {
    setSaving(true)
    try {
      await Program.activate({
        template_id: template.id,
        start_date: v.start_date.format('YYYY-MM-DD'),
        maxes: rows.map((r, i) => ({ exercise_name: r.exercise_name, one_rm: v.maxes?.[i] })).filter(m => m.one_rm),
      })
      message.success('Plan activado')
      navigate('/program')
    } catch (e) {
      const errs = e.response?.data?.errors
      message.error((errs && Object.values(errs)[0][0]) || e.response?.data?.message || 'No se pudo activar')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Modal open={open} title={`Activar: ${template.name}`} okText="Activar" cancelText="Cancelar"
      onCancel={onClose} onOk={() => form.submit()} confirmLoading={saving} destroyOnClose>
      {!rows ? <Spin /> : (
        <Form form={form} layout="vertical" onFinish={submit}
          initialValues={{ start_date: nextMonday(), maxes: rows.map(r => r.one_rm ?? r.epley ?? null) }}>
          <Form.Item name="start_date" label="Empieza el lunes" rules={[{ required: true, message: 'Elige la fecha' }]}>
            <DatePicker format="DD/MM/YYYY" style={{ width: '100%' }} inputReadOnly
              disabledDate={d => d.day() !== 1 || d.isBefore(mondayOf(dayjs()), 'day')} />
          </Form.Item>
          <div style={{ marginBottom: 8, fontWeight: 600 }}>Tus 1RM (kg)</div>
          {rows.map((r, i) => (
            <Form.Item key={r.exercise_name} name={['maxes', i]} label={r.exercise_name} extra={hint(r)}>
              <InputNumber min={1} max={1000} step={2.5} inputMode="decimal" style={{ width: '100%' }} />
            </Form.Item>
          ))}
        </Form>
      )}
    </Modal>
  )
}
```

- [ ] **Step 3: Detalle de la plantilla**

`frontend/src/pages/ProgramTemplateDetail.jsx`:

```jsx
import { useEffect, useMemo, useState } from 'react'
import { Button, Card, Col, Collapse, List, Row, Segmented, Space, Tag, Tooltip, Typography } from 'antd'
import { useNavigate, useParams } from 'react-router-dom'
import { Program, ProgramTemplates } from '../api/client.js'
import { LoadingState, ErrorState } from '../components/States.jsx'
import RichText from '../components/program/RichText.jsx'
import PrescriptionList from '../components/program/PrescriptionList.jsx'
import ActivateModal from '../components/program/ActivateModal.jsx'

const WEEKDAY = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo']

export default function ProgramTemplateDetail() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [tpl, setTpl] = useState(null)
  const [current, setCurrent] = useState(null)
  const [error, setError] = useState(false)
  const [block, setBlock] = useState(1)
  const [activateOpen, setActivateOpen] = useState(false)

  const load = () => {
    setError(false)
    Promise.all([ProgramTemplates.get(id), Program.current()])
      .then(([t, c]) => { setTpl(t); setCurrent(c) })
      .catch(() => setError(true))
  }
  useEffect(load, [id])

  // Semanas de cada bloque dentro del macrociclo: "Semanas 1-4"
  const ranges = useMemo(() => {
    let start = 0
    return (tpl?.blocks ?? []).map(b => { const r = [start + 1, start + b.weeks]; start += b.weeks; return r })
  }, [tpl])

  if (error) return <ErrorState onRetry={load} />
  if (!tpl) return <LoadingState rows={3} />

  const blockId = tpl.blocks.find(b => b.position === block)?.id

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Card>
        <Typography.Title level={4} style={{ marginTop: 0 }}>{tpl.name}</Typography.Title>
        <p style={{ opacity: 0.75 }}>{tpl.description}</p>
        <Space wrap>
          <Tooltip title={current ? 'Ya tienes un plan activo o en pausa' : null}>
            <Button type="primary" size="large" disabled={!!current} onClick={() => setActivateOpen(true)}>Activar</Button>
          </Tooltip>
          {current && <Button onClick={() => navigate('/program')}>Ver mi plan</Button>}
        </Space>
      </Card>

      <Row gutter={[16, 16]}>
        {tpl.blocks.map((b, i) => (
          <Col xs={24} md={8} key={b.id}>
            <Card size="small" title={`${b.position}. ${b.name}`} extra={<Tag>Semanas {ranges[i][0]}-{ranges[i][1]}</Tag>}>
              <div style={{ fontWeight: 600, marginBottom: 6 }}>{b.goal}</div>
              <div style={{ opacity: 0.75, fontSize: 13 }}>{b.note}</div>
              {b.deload_week && <div style={{ opacity: 0.6, fontSize: 12, marginTop: 6 }}>Semana {b.deload_week}: descarga</div>}
            </Card>
          </Col>
        ))}
      </Row>

      <Card title="Semana tipo"
        extra={<Segmented value={block} onChange={setBlock}
          options={tpl.blocks.map(b => ({ value: b.position, label: `Bloque ${b.position}` }))} />}>
        <Collapse ghost items={tpl.days.map(d => ({
          key: d.id,
          label: <span><b>{WEEKDAY[d.weekday]}</b> · {d.name}{d.description ? <span style={{ opacity: 0.6 }}> — {d.description}</span> : null}</span>,
          collapsible: d.kind === 'rest' ? 'disabled' : undefined,
          children: <PrescriptionList raw items={d.items.filter(it => it.template_block_id === blockId)} />,
        }))} />
      </Card>

      <Collapse items={[{
        key: 'why',
        label: <b>Por qué este programa</b>,
        children: (
          <>
            <RichText text={tpl.rationale} />
            <List size="small" header={<b>Objetivo de cada bloque</b>} dataSource={tpl.blocks}
              renderItem={b => <List.Item><span><b>{b.name}:</b> {b.note}</span></List.Item>} />
          </>
        ),
      }]} />

      <ActivateModal template={tpl} open={activateOpen} onClose={() => setActivateOpen(false)} />
    </Space>
  )
}
```

- [ ] **Step 4: Rutas y menú del usuario en `App.jsx`**

1. Imports: agregar `ScheduleOutlined` a la lista de `@ant-design/icons` y:

```jsx
import ProgramLibrary from './pages/ProgramLibrary.jsx'
import ProgramTemplateDetail from './pages/ProgramTemplateDetail.jsx'
import ActiveProgram from './pages/ActiveProgram.jsx'
```

2. Debajo de `const nav = [...]`:

```jsx
// Páginas del módulo de periodización: fuera de la barra de pestañas a propósito
// (con el módulo apagado la navegación no cambia).
const pageTitle = (path) =>
  nav.find(i => i.key === path)?.label
  || (path === '/programs' ? 'Programas' : path === '/program' ? 'Mi plan' : path.startsWith('/programs/') ? 'Programa' : 'Gym Tracker')
```

3. En `Routed`, antes de la ruta `*`:

```jsx
      <Route path="/programs" element={<ProgramLibrary />} />
      <Route path="/programs/:id" element={<ProgramTemplateDetail />} />
      <Route path="/program" element={<ActiveProgram />} />
```

4. En `UserMenu`, el ítem nuevo antes de `logout`:

```jsx
      { key: 'programs', icon: <ScheduleOutlined />, label: 'Programas', onClick: () => navigate('/programs') },
```

5. En `DesktopShell`, reemplazar `{nav.find(i => i.key === location.pathname)?.label || 'Gym Tracker'}` por `{pageTitle(location.pathname)}`.

Para que compile antes de la tarea 15, crear `frontend/src/pages/ActiveProgram.jsx` provisional:

```jsx
export default function ActiveProgram() { return null }
```

- [ ] **Step 5: Verificar que compila**

Run: `pnpm --dir frontend build`
Expected: build OK.

- [ ] **Step 6: Commit**

```bash
git add frontend/src/pages/ProgramLibrary.jsx frontend/src/pages/ProgramTemplateDetail.jsx frontend/src/pages/ActiveProgram.jsx frontend/src/components/program/ActivateModal.jsx frontend/src/App.jsx
git commit -m "feat(periodizacion): biblioteca, detalle con por qué y activación del plan"
```

---

### Task 14: Frontend — tarjeta "Hoy" en el Resumen

**Files:**
- Create: `frontend/src/components/program/TodayCard.jsx`
- Modify: `frontend/src/pages/Dashboard.jsx`

- [ ] **Step 1: Tarjeta**

`frontend/src/components/program/TodayCard.jsx`:

```jsx
import { useEffect, useState } from 'react'
import { Button, Card, Space, Tag, message } from 'antd'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { Program } from '../../api/client.js'
import PrescriptionList from './PrescriptionList.jsx'

// Sesión sugerida del día. Sin plan activo no renderiza nada: el Resumen queda igual.
export default function TodayCard() {
  const navigate = useNavigate()
  const [today, setToday] = useState(null)
  const [busy, setBusy] = useState(false)

  const load = () => Program.today().then(setToday).catch(() => setToday(null))
  useEffect(() => { load() }, [])

  if (!today || today.status === 'off') return null

  const pos = today.position
  const resume = async () => {
    setBusy(true)
    try { await Program.resume(); message.success('Plan retomado'); await load() }
    catch (e) { message.error(e.response?.data?.message || 'No se pudo retomar') }
    finally { setBusy(false) }
  }

  const tags = pos && !pos.is_transition && (
    <Space size={4} wrap>
      <Tag>Semana {pos.plan_week}</Tag>
      <Tag color={pos.is_deload ? 'blue' : 'default'}>{pos.is_deload ? 'Descarga' : 'Carga'}</Tag>
      {pos.is_test && <Tag color="gold">Test</Tag>}
    </Space>
  )

  let title = 'Hoy'
  let body = null
  switch (today.status) {
    case 'session':
      title = `Hoy · ${today.day.name}`
      body = (
        <>
          <PrescriptionList items={today.items} />
          {today.workout_id ? (
            <Space style={{ marginTop: 12 }}>
              <Tag color="green">Ya registraste esta sesión</Tag>
              <Button onClick={() => navigate('/history')}>Ver historial</Button>
            </Space>
          ) : (
            <Space wrap style={{ marginTop: 12 }}>
              <Button type="primary" size="large" onClick={() => navigate('/log?plan=1')}>Usar sesión sugerida</Button>
              <Button size="large" onClick={() => navigate('/log')}>Registrar sesión libre</Button>
            </Space>
          )}
        </>
      )
      break
    case 'rest':
      body = 'Hoy toca descanso.'
      break
    case 'transition':
      body = 'Semana de transición: actividad libre, sin cargas pesadas.'
      break
    case 'paused':
      body = (
        <Space wrap>
          <span>Tu plan está en pausa.</span>
          <Button type="primary" loading={busy} onClick={resume}>Retomar</Button>
        </Space>
      )
      break
    case 'not_started':
      body = `Tu plan empieza el lunes ${dayjs(today.start_date).format('DD/MM')}.`
      break
    case 'finished':
      body = 'Terminaste el plan. Puedes reiniciarlo o desactivarlo desde "Mi plan".'
      break
    default:
      return null
  }

  return (
    <Card title={title} style={{ marginBottom: 16 }}
      extra={<Space>{tags}<Button type="link" onClick={() => navigate('/program')}>Mi plan</Button></Space>}>
      {body}
    </Card>
  )
}
```

- [ ] **Step 2: Conectar en el Resumen**

En `frontend/src/pages/Dashboard.jsx`:

1. Agregar `import TodayCard from '../components/program/TodayCard.jsx'`.
2. Cambiar `export default function Dashboard() {` por `function DashboardStats() {`.
3. Al final del archivo:

```jsx
// La tarjeta "Hoy" solo aparece con un plan activo o en pausa.
export default function Dashboard() {
  return (
    <>
      <TodayCard />
      <DashboardStats />
    </>
  )
}
```

- [ ] **Step 3: Verificar que compila**

Run: `pnpm --dir frontend build`
Expected: build OK.

- [ ] **Step 4: Commit**

```bash
git add frontend/src/components/program/TodayCard.jsx frontend/src/pages/Dashboard.jsx
git commit -m "feat(periodizacion): tarjeta Hoy con la sesión sugerida en el Resumen"
```

---

### Task 15: Frontend — pantalla "Mi plan" con sus acciones

**Files:**
- Create: `frontend/src/components/program/MoveMacroModal.jsx`
- Modify: `frontend/src/pages/ActiveProgram.jsx` (reemplaza el provisional)

- [ ] **Step 1: Modal para mover un macrociclo**

`frontend/src/components/program/MoveMacroModal.jsx`:

```jsx
import { useState } from 'react'
import { DatePicker, Form, Modal, Select, message } from 'antd'
import dayjs from 'dayjs'
import { Program } from '../../api/client.js'
import { mondayOf } from '../../utils/program.js'

export default function MoveMacroModal({ program, open, onClose, onDone }) {
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const notStarted = program.state.status === 'not_started'
  const currentMacro = program.state.position?.macro ?? 0
  const macros = Array.from({ length: program.template.macro_count }, (_, i) => i + 1)
    .filter(m => (m === 1 ? notStarted : m > currentMacro))

  const submit = async (v) => {
    setSaving(true)
    try {
      await Program.move({ macro: v.macro, start_date: v.start_date.format('YYYY-MM-DD') })
      message.success('Macrociclo movido')
      onDone()
    } catch (e) {
      const errs = e.response?.data?.errors
      message.error((errs && Object.values(errs)[0][0]) || e.response?.data?.message || 'No se pudo mover')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Modal open={open} title="Mover un macrociclo" okText="Mover" cancelText="Cancelar"
      onCancel={onClose} onOk={() => form.submit()} confirmLoading={saving} destroyOnClose>
      <p style={{ opacity: 0.7 }}>Los macrociclos siguientes se corren con él. Solo se pueden mover los que aún no empezaron.</p>
      <Form form={form} layout="vertical" onFinish={submit} initialValues={{ macro: macros[0] }}>
        <Form.Item name="macro" label="Macrociclo" rules={[{ required: true }]}>
          <Select options={macros.map(m => ({ value: m, label: `Macrociclo ${m}` }))} />
        </Form.Item>
        <Form.Item name="start_date" label="Nuevo lunes de inicio" rules={[{ required: true, message: 'Elige la fecha' }]}>
          <DatePicker format="DD/MM/YYYY" style={{ width: '100%' }} inputReadOnly
            disabledDate={d => d.day() !== 1 || !d.isAfter(mondayOf(dayjs()), 'day')} />
        </Form.Item>
      </Form>
    </Modal>
  )
}
```

- [ ] **Step 2: Pantalla del plan activo**

`frontend/src/pages/ActiveProgram.jsx`:

```jsx
import { useEffect, useState } from 'react'
import { Button, Card, Collapse, Descriptions, Popconfirm, Space, Tag, message } from 'antd'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { Program } from '../api/client.js'
import { LoadingState, ErrorState } from '../components/States.jsx'
import PrescriptionList from '../components/program/PrescriptionList.jsx'
import MoveMacroModal from '../components/program/MoveMacroModal.jsx'
import { STATUS_LABEL, positionLabel } from '../utils/program.js'

function dayStatus(d) {
  if (d.day.kind === 'rest') return <Tag>Descanso</Tag>
  if (d.workout_id) return <Tag color="green">Hecha</Tag>
  if (d.date && dayjs(d.date).isBefore(dayjs(), 'day')) return <Tag color="orange">No hecha</Tag>
  return <Tag color="blue">Pendiente</Tag>
}

export default function ActiveProgram() {
  const navigate = useNavigate()
  const [program, setProgram] = useState(undefined)
  const [week, setWeek] = useState(null)
  const [error, setError] = useState(false)
  const [busy, setBusy] = useState(false)
  const [moveOpen, setMoveOpen] = useState(false)

  const load = async () => {
    setError(false)
    try {
      const p = await Program.current()
      if (!p) { navigate('/programs', { replace: true }); return }
      setProgram(p)
      const n = p.state.position?.plan_week
      setWeek(n ? await Program.week(n) : null)
    } catch {
      setError(true)
    }
  }
  useEffect(() => { load() }, [])

  const act = (fn, ok, after) => async () => {
    setBusy(true)
    try { await fn(); message.success(ok); after ? after() : await load() }
    catch (e) { message.error(e.response?.data?.message || 'No se pudo completar') }
    finally { setBusy(false) }
  }

  if (error) return <ErrorState onRetry={load} />
  if (!program) return <LoadingState rows={3} />

  const { state, template } = program
  const pos = state.position
  const status = program.status === 'paused' ? 'paused' : state.status
  const active = program.status === 'active'

  return (
    <Space direction="vertical" size={16} style={{ width: '100%' }}>
      <Card title={template.name} extra={<Tag color={status === 'paused' ? 'orange' : 'green'}>{STATUS_LABEL[status]}</Tag>}>
        <Descriptions size="small" column={{ xs: 1, md: 2 }} items={[
          { key: 'w', label: 'Semana del plan', children: pos ? `${pos.plan_week} de ${program.total_weeks}` : '—' },
          { key: 'p', label: 'Posición', children: positionLabel(pos, template.blocks) || '—' },
          { key: 't', label: 'Tipo de semana', children: !pos ? '—' : pos.is_transition ? 'Transición' : pos.is_deload ? (pos.is_test ? 'Descarga + test' : 'Descarga') : 'Carga' },
          { key: 's', label: 'Inicio', children: dayjs(program.start_date).format('DD/MM/YYYY') },
        ]} />
        <Space wrap style={{ marginTop: 16 }}>
          {active && <Button loading={busy} onClick={act(Program.pause, 'Plan en pausa')}>Pausar</Button>}
          {program.status === 'paused' && <Button type="primary" loading={busy} onClick={act(Program.resume, 'Plan retomado')}>Retomar</Button>}
          {active && state.status === 'active' && (
            <Popconfirm title="¿Saltar al siguiente bloque?" description="Lo que queda de este bloque se omite."
              okText="Saltar" cancelText="Cancelar" onConfirm={act(Program.skipBlock, 'Saltaste al siguiente bloque')}>
              <Button disabled={busy}>Saltar al siguiente bloque</Button>
            </Popconfirm>
          )}
          {active && <Button disabled={busy} onClick={() => setMoveOpen(true)}>Mover macrociclo</Button>}
          <Popconfirm title="¿Reiniciar desde la semana 1?" description="Empieza de nuevo este lunes. Tus sesiones anteriores se conservan."
            okText="Reiniciar" cancelText="Cancelar" onConfirm={act(Program.restart, 'Plan reiniciado')}>
            <Button disabled={busy}>Reiniciar</Button>
          </Popconfirm>
          <Popconfirm title="¿Desactivar el plan?" description="Tus sesiones y su historial se conservan; solo dejan de estar vinculadas al plan."
            okText="Desactivar" okButtonProps={{ danger: true }} cancelText="Cancelar"
            onConfirm={act(Program.deactivate, 'Plan desactivado', () => navigate('/programs'))}>
            <Button danger disabled={busy}>Desactivar</Button>
          </Popconfirm>
        </Space>
      </Card>

      {week && (
        <Card title={`Semana ${week.plan_week}`}>
          <Collapse ghost items={week.days.map(d => ({
            key: d.day.id,
            label: (
              <Space wrap>
                <b>{d.date ? dayjs(d.date).format('ddd DD/MM') : ''}</b>
                <span>{d.day.name}</span>
                {dayStatus(d)}
              </Space>
            ),
            collapsible: d.items.length ? undefined : 'disabled',
            children: <PrescriptionList items={d.items} />,
          }))} />
        </Card>
      )}

      <MoveMacroModal program={program} open={moveOpen} onClose={() => setMoveOpen(false)}
        onDone={() => { setMoveOpen(false); load() }} />
    </Space>
  )
}
```

- [ ] **Step 3: Verificar que compila**

Run: `pnpm --dir frontend build`
Expected: build OK.

- [ ] **Step 4: Commit**

```bash
git add frontend/src/pages/ActiveProgram.jsx frontend/src/components/program/MoveMacroModal.jsx
git commit -m "feat(periodizacion): pantalla Mi plan con pausar, retomar, saltar, mover, reiniciar y desactivar"
```

---

### Task 16: Frontend — registrar la sesión del plan, e Historial

**Files:**
- Create: `frontend/src/components/program/PlanSessionLogger.jsx`
- Modify: `frontend/src/pages/LogWorkout.jsx`, `frontend/src/pages/History.jsx`

- [ ] **Step 1: Registro de la sesión sugerida**

`frontend/src/components/program/PlanSessionLogger.jsx`:

```jsx
import { useEffect, useRef, useState } from 'react'
import { Alert, Button, Card, Input, InputNumber, Result, Select, Space, Tag, Typography, message } from 'antd'
import { useNavigate } from 'react-router-dom'
import dayjs from 'dayjs'
import { Exercises, Program, Workouts } from '../../api/client.js'
import { LoadingState, ErrorState } from '../States.jsx'
import PrescriptionList from './PrescriptionList.jsx'
import { COMPARE_TAG, compareSet, fmtKg, loggable, prescriptionLine } from '../../utils/program.js'

const blankSets = (it) => Array.from({ length: it.sets || 1 }, () => ({
  weight: it.target_weight ?? null, reps: it.reps_max ?? null, rir: null,
}))

function SavedSummary({ workout, skipped, onDone }) {
  return (
    <Card title="Sesión guardada">
      {workout.type === 'activity'
        ? <p>{workout.duration_minutes} min de actividad.</p>
        : (workout.sets || []).map(s => {
          const tag = COMPARE_TAG[compareSet(s)]
          return (
            <div key={s.id} style={{ display: 'flex', justifyContent: 'space-between', gap: 8, padding: '4px 0', flexWrap: 'wrap' }}>
              <span>{s.exercise?.name} · {fmtKg(s.weight)} kg × {s.reps}{s.rir != null ? ` · RIR ${s.rir}` : ''}</span>
              <span>
                {s.target_reps != null && (
                  <span style={{ opacity: 0.6, fontSize: 12, marginInlineEnd: 6 }}>
                    obj. {s.target_weight != null ? `${fmtKg(s.target_weight)} kg × ` : ''}{s.target_reps}
                  </span>
                )}
                {tag && <Tag color={tag.color}>{tag.label}</Tag>}
              </span>
            </div>
          )
        })}
      {skipped.length > 0 && <Alert style={{ marginTop: 12 }} type="info" message={`Saltados: ${skipped.join(', ')}`} />}
      <Button type="primary" style={{ marginTop: 16 }} onClick={onDone}>Volver al resumen</Button>
    </Card>
  )
}

// Se abre desde "Usar sesión sugerida" (/log?plan=1). El registro libre no cambia.
export default function PlanSessionLogger() {
  const navigate = useNavigate()
  const [status, setStatus] = useState('loading')
  const [today, setToday] = useState(null)
  const [exercises, setExercises] = useState([])
  const [rows, setRows] = useState([])
  const [duration, setDuration] = useState(null)
  const [notes, setNotes] = useState('')
  const [saving, setSaving] = useState(false)
  const [saved, setSaved] = useState(null)
  const startedAt = useRef(dayjs())

  const load = () => {
    setStatus('loading')
    Promise.all([Program.today(), Exercises.list()])
      .then(([t, ex]) => {
        setToday(t)
        setExercises(ex)
        if (t.status === 'session') {
          setRows(t.items.filter(loggable).map(it => ({ item: it, exercise_id: it.exercise_id, skipped: false, sets: blankSets(it) })))
          const mins = t.items.filter(it => !loggable(it)).reduce((s, it) => s + (it.duration_minutes || 0), 0)
          setDuration(t.day.kind === 'activity' ? (mins || null) : null)
        }
        setStatus('ok')
      })
      .catch(() => setStatus('error'))
  }
  useEffect(load, [])

  const patchRow = (i, patch) => setRows(rs => rs.map((r, j) => (j === i ? { ...r, ...patch } : r)))
  const patchSet = (i, k, patch) => setRows(rs => rs.map((r, j) => (j !== i ? r
    : { ...r, sets: r.sets.map((s, m) => (m === k ? { ...s, ...patch } : s)) })))
  const addSet = (i) => setRows(rs => rs.map((r, j) => (j !== i ? r
    : { ...r, sets: [...r.sets, { ...(r.sets[r.sets.length - 1] ?? blankSets(r.item)[0]) }] })))
  const removeSet = (i) => setRows(rs => rs.map((r, j) => (j !== i ? r : { ...r, sets: r.sets.slice(0, -1) })))

  if (status === 'loading') return <LoadingState rows={3} />
  if (status === 'error') return <ErrorState onRetry={load} />
  if (saved) {
    return <SavedSummary workout={saved} skipped={rows.filter(r => r.skipped).map(r => r.item.exercise_name)} onDone={() => navigate('/')} />
  }
  if (today.status !== 'session') {
    return (
      <Result status="info" title="Hoy no hay sesión del plan" subTitle="Puedes registrar una sesión libre como siempre."
        extra={<Button type="primary" onClick={() => navigate('/log')}>Registrar sesión libre</Button>} />
    )
  }
  if (today.workout_id) {
    return (
      <Result status="success" title="Ya registraste la sesión de hoy"
        extra={<Button onClick={() => navigate('/history')}>Ver historial</Button>} />
    )
  }

  const isActivity = today.day.kind === 'activity'

  const save = async () => {
    const sets = isActivity ? [] : rows.filter(r => !r.skipped).flatMap(r => r.sets.filter(s => s.reps).map(s => ({
      exercise_id: r.exercise_id, template_item_id: r.item.template_item_id,
      reps: s.reps, weight: s.weight ?? 0, rir: s.rir ?? null,
    })))
    if (!isActivity && sets.length === 0) return message.warning('Registra al menos una serie')
    if (sets.some(s => !s.exercise_id)) return message.warning('Elige el ejercicio de cada fila')
    if (isActivity && !duration) return message.warning('Indica la duración')

    const start = startedAt.current
    const end = dayjs()
    const mins = end.diff(start, 'minute')
    setSaving(true)
    try {
      const w = await Workouts.create({
        type: isActivity ? 'activity' : 'strength',
        name: today.day.name,
        date: today.date,
        started_at: start.format('YYYY-MM-DD HH:mm:ss'),
        ended_at: end.format('YYYY-MM-DD HH:mm:ss'),
        duration_minutes: isActivity ? duration : (mins >= 0 && mins <= 1440 ? mins : null),
        notes: notes.trim() || null,
        user_program_id: today.program_id,
        program_week: today.position.plan_week,
        template_day_id: today.day.id,
        sets: sets.map((s, i) => ({ ...s, set_number: i + 1 })),
      })
      setSaved(w)
      message.success('Sesión guardada')
    } catch (e) {
      const errs = e.response?.data?.errors
      message.error((errs && Object.values(errs)[0][0]) || e.response?.data?.message || 'Error al guardar')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Space direction="vertical" size={12} style={{ width: '100%' }}>
      <Card title={`${today.day.name} · semana ${today.position.plan_week}`}
        extra={<Tag color={today.position.is_deload ? 'blue' : 'default'}>{today.position.is_deload ? 'Descarga' : 'Carga'}</Tag>}>
        {isActivity
          ? <PrescriptionList items={today.items} />
          : <Typography.Text type="secondary">{today.day.description}</Typography.Text>}
      </Card>

      {!isActivity && rows.map((r, i) => (
        <Card key={r.item.template_item_id} size="small" style={r.skipped ? { opacity: 0.5 } : undefined}
          title={<span>{r.item.exercise_name}{r.item.note && <span style={{ opacity: 0.6, fontWeight: 400 }}> · {r.item.note}</span>}</span>}
          extra={<Button size="small" onClick={() => patchRow(i, { skipped: !r.skipped })}>{r.skipped ? 'Restaurar' : 'Saltar'}</Button>}>
          <div style={{ fontSize: 13, opacity: 0.75, marginBottom: 8 }}>Objetivo: {prescriptionLine(r.item)}</div>
          {!r.skipped && (
            <>
              <Select showSearch optionFilterProp="label" placeholder="Elige el ejercicio" style={{ width: '100%', marginBottom: 8 }}
                value={r.exercise_id ?? undefined} onChange={v => patchRow(i, { exercise_id: v })}
                options={exercises.map(e => ({ value: e.id, label: e.name }))} />
              {r.sets.map((s, k) => (
                <Space key={k} wrap style={{ marginBottom: 6 }}>
                  <span style={{ display: 'inline-block', width: 58 }}>Serie {k + 1}</span>
                  <InputNumber inputMode="decimal" min={0} step={2.5} value={s.weight} addonAfter="kg" style={{ width: 130 }}
                    onChange={v => patchSet(i, k, { weight: v })} />
                  <InputNumber inputMode="numeric" min={1} value={s.reps} addonAfter="reps" style={{ width: 120 }}
                    onChange={v => patchSet(i, k, { reps: v })} />
                  <InputNumber inputMode="numeric" min={0} max={10} value={s.rir} addonBefore="RIR" style={{ width: 110 }}
                    onChange={v => patchSet(i, k, { rir: v })} />
                </Space>
              ))}
              <Space>
                <Button size="small" onClick={() => addSet(i)}>+ Serie</Button>
                {r.sets.length > 1 && <Button size="small" onClick={() => removeSet(i)}>− Serie</Button>}
              </Space>
            </>
          )}
        </Card>
      ))}

      <Card size="small">
        {isActivity && (
          <div style={{ marginBottom: 8 }}>
            <InputNumber min={1} max={1440} value={duration} onChange={setDuration} addonAfter="min" />
          </div>
        )}
        <Input.TextArea rows={2} placeholder="Notas de la sesión" value={notes} onChange={e => setNotes(e.target.value)} />
      </Card>

      <Space wrap>
        <Button type="primary" size="large" loading={saving} onClick={save}>Guardar sesión</Button>
        <Button size="large" onClick={() => navigate('/log')}>Registrar sesión libre</Button>
      </Space>
    </Space>
  )
}
```

- [ ] **Step 2: Conectar en `LogWorkout.jsx`**

1. Línea 11: `import { useLocation, useNavigate, useSearchParams } from 'react-router-dom'`.
2. Agregar `import PlanSessionLogger from '../components/program/PlanSessionLogger.jsx'`.
3. Línea 41: cambiar `export default function LogWorkout() {` por `function FreeLogWorkout() {`.
4. Agregar antes de `function FreeLogWorkout()`:

```jsx
// Con ?plan=1 se registra la sesión sugerida del plan; sin él, el registro libre de siempre.
export default function LogWorkout() {
  const [params] = useSearchParams()
  return params.get('plan') ? <PlanSessionLogger /> : <FreeLogWorkout />
}
```

5. En `startEdit`, conservar el vínculo de cada serie al editar desde Historial. Dentro del `map` de `setSets`, después de `weight: Number(s.weight ?? 0),`:

```jsx
      rir: s.rir ?? null,
      template_item_id: s.template_item_id ?? null,
```

6. En `finish`, reemplazar el `map` de `sets` del payload por:

```jsx
      sets: sets.map((s, i) => ({
        exercise_id: s.exercise_id, set_number: i + 1,
        reps: s.reps, weight: s.weight,
        // Solo las sesiones del plan traen estos campos; las libres se envían igual que antes.
        ...(s.template_item_id ? { template_item_id: s.template_item_id, rir: s.rir ?? null } : {}),
      })),
```

- [ ] **Step 3: Historial**

En `frontend/src/pages/History.jsx`:

1. Reemplazar `title={w.name || dayjs(w.date).format('DD/MM/YYYY')}` por:

```jsx
                  title={
                    <span>
                      {w.name || dayjs(w.date).format('DD/MM/YYYY')}
                      {w.user_program_id && w.program_week && (
                        <Tag color="gold" style={{ marginInlineStart: 6 }}>Plan · S{w.program_week}</Tag>
                      )}
                    </span>
                  }
```

2. Reemplazar el contenido del `<span style={{ fontSize: 12 }}>` del `label` por:

```jsx
                          {dayjs(w.date).format('ddd DD/MM')} ·{' '}
                          {w.type === 'activity'
                            ? `Actividad · ${w.duration_minutes ?? 0} min`
                            : <>{w.sets?.length || 0} series · {workoutVolume(w)} kg{w.duration_minutes ? ` · ${w.duration_minutes} min` : ''}</>}
```

3. Las sesiones de actividad no tienen series y el editor libre exige series: ocultar Editar para ellas. Reemplazar `actions={[` por `actions={[` con el botón condicionado:

```jsx
                actions={[
                  w.type !== 'activity' && (
                    <Button key="e" type="text" size="small" icon={<EditOutlined />}
                      onClick={() => navigate('/log', { state: { editId: w.id } })} />
                  ),
```

(el `Popconfirm` de borrar queda igual) y cerrar ese arreglo con `].filter(Boolean)}` en vez de `]}`, para no dejar un hueco vacío en las acciones.

- [ ] **Step 4: Verificar que compila**

Run: `pnpm --dir frontend build`
Expected: build OK.

- [ ] **Step 5: Commit**

```bash
git add frontend/src/components/program/PlanSessionLogger.jsx frontend/src/pages/LogWorkout.jsx frontend/src/pages/History.jsx
git commit -m "feat(periodizacion): registrar la sesión del plan con RIR y comparación contra objetivo"
```

---

### Task 17: Verificación en el navegador

**Files:** ninguno (solo si aparece un bug: corregir en el archivo que corresponda, con su test si es backend).

- [ ] **Step 1: Base de datos de prueba**

`.claude/launch.json` (config `api`) usa SQLite en `DB_DATABASE`. Si ese archivo no existe, crearlo vacío y migrar con esas mismas variables:

```bash
cd backend && DB_CONNECTION=sqlite DB_DATABASE=<ruta del launch.json> php artisan migrate --force
```

- [ ] **Step 2: Levantar `api` y `web`** con `preview_start` (nombres `api` y `web`).

- [ ] **Step 3: Módulo apagado.** Registrar un usuario nuevo y comprobar: Resumen sin tarjeta "Hoy", barra con las 6 pestañas de siempre, registrar una sesión libre como antes y verla en Historial sin etiqueta. Sin errores en consola.

- [ ] **Step 4: Activar.** Menú del usuario → Programas → Ver detalle: bloques, semana tipo por bloque, "Por qué este programa". Activar con el lunes de esta semana y los 1RM. Llega a "Mi plan".

- [ ] **Step 5: Hoy y registro.** Resumen muestra "Hoy" con la sesión del día (o descanso). Si es día de fuerza: "Usar sesión sugerida", cambiar un ejercicio, saltar otro, cargar RIR, guardar y ver el resumen con Cumplida / Por encima / Por debajo. En Historial aparece con "Plan · S1". "Registrar sesión libre" abre el registro de siempre.

- [ ] **Step 6: Acciones.** En "Mi plan": Pausar → Resumen dice "Plan en pausa · Retomar"; Retomar; Saltar al siguiente bloque cambia la semana; Desactivar → vuelve a Programas, la sesión sigue en Historial sin etiqueta y el Resumen ya no muestra "Hoy".

- [ ] **Step 7: Móvil.** `resize_window` preset `mobile`: la barra inferior sigue con 6 pestañas; "Programas" está en el menú del usuario; las tarjetas y el registro se leen bien. Volver a `desktop`.

- [ ] **Step 8: Suite final**

Run: `cd backend && php artisan test`
Expected: PASS.

---

## Self-review (hecho al escribir el plan)

- **Cobertura del spec (entrega 1):** carácter opcional (tareas 1, 10, 11, 14, 16), plantilla y biblioteca (2, 9, 13), activar con fecha y 1RM (6, 13), "Hoy" con sugerida / libre (7, 14), acciones (8, 15), sesión vinculada con RIR, comparación, saltar y cambiar ejercicios (10, 16), "Por qué este programa" (2, 13), sesiones de actividad (10, 16), Historial (16), tests de módulo apagado, progresión y descargas (3-5, 11).
- **Decisión agregada:** `template_items.muscle_group` (no estaba en el spec) para poder crear el ejercicio en el catálogo del usuario al activar.
- **Limitación conocida:** las sesiones de actividad no se editan desde Historial (el editor libre exige series); se pueden borrar y volver a registrar. Entra en la entrega 2 si hace falta.
- **Fuera de esta entrega:** calendario de 12 semanas, comentarios, autorregulación, test de semana 12, gráficos de contactos.
