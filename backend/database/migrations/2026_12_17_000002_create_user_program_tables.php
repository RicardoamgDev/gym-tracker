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
