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
