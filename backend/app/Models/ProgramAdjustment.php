<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProgramAdjustment extends Model
{
    protected $fillable = ['user_program_id', 'type', 'plan_week', 'effective_date', 'shift_weeks', 'meta'];

    protected $casts = [
        'effective_date' => 'date',
        'meta'           => 'array',
    ];
}
