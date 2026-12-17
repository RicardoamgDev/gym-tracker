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
