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
