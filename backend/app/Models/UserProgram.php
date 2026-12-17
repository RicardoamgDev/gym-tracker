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
