<?php

use Database\Seeders\MuscleGroupSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las categorías (grupos musculares) creadas por un usuario dejan de verse
 * para los demás.
 *
 *   - Las categorías base del seeder siguen siendo globales (user_id = null):
 *     las ve todo el mundo y nadie las posee.
 *   - Cada categoría creada a mano pasa al usuario cuyos ejercicios la usan.
 *     Si la usan varios usuarios, cada uno recibe su propia copia y sus
 *     ejercicios se repuntan a ella.
 *   - Una categoría creada a mano que no usa nadie queda global: no se puede
 *     saber quién la creó y borrarla perdería datos.
 *
 * El nombre pasa de ser único global a único por (user_id, name).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('muscle_groups', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->dropUnique(['name']);
            $table->unique(['user_id', 'name']);
        });

        $baseNames = array_column(MuscleGroupSeeder::data(), 'name');

        DB::table('muscle_groups')
            ->whereNotIn('name', $baseNames)
            ->orderBy('id')
            ->get()
            ->each(function ($group) {
                DB::transaction(function () use ($group) {
                    $userIds = DB::table('exercises')
                        ->where('muscle_group_id', $group->id)
                        ->whereNotNull('user_id')
                        ->distinct()
                        ->orderBy('user_id')
                        ->pluck('user_id');

                    if ($userIds->isEmpty()) {
                        return;
                    }

                    // El primer usuario se queda con la original...
                    DB::table('muscle_groups')->where('id', $group->id)
                        ->update(['user_id' => $userIds->shift()]);

                    // ...y el resto recibe una copia propia.
                    foreach ($userIds as $userId) {
                        $copyId = DB::table('muscle_groups')->insertGetId([
                            'user_id'    => $userId,
                            'name'       => $group->name,
                            'color'      => $group->color,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        DB::table('exercises')
                            ->where('muscle_group_id', $group->id)
                            ->where('user_id', $userId)
                            ->update(['muscle_group_id' => $copyId]);
                    }
                });
            });
    }

    public function down(): void
    {
        // No se revierte: devolver el nombre único global chocaría con las
        // copias por usuario creadas en up().
    }
};
