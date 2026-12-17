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
