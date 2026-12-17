<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mínimo del rango de repeticiones del objetivo (target_reps guarda el máximo). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_sets', function (Blueprint $t) {
            $t->unsignedTinyInteger('target_reps_min')->nullable()->after('target_reps');
        });
    }

    public function down(): void
    {
        Schema::table('workout_sets', function (Blueprint $t) {
            $t->dropColumn('target_reps_min');
        });
    }
};
