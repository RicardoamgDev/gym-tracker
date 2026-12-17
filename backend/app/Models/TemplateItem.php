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
