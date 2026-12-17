<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workout extends Model
{
    protected $fillable = [
        'user_id', 'name', 'date', 'started_at', 'ended_at', 'duration_minutes', 'notes',
        'type', 'user_program_id', 'program_week', 'template_day_id',
    ];

    // Valor por defecto también en memoria (antes de releer de la base).
    protected $attributes = ['type' => 'strength'];

    protected $casts = [
        'date'       => 'date:Y-m-d',
        'started_at' => 'datetime',
        'ended_at'   => 'datetime',
    ];

    public function sets(): HasMany
    {
        return $this->hasMany(WorkoutSet::class);
    }
}
