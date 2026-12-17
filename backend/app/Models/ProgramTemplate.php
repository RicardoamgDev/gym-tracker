<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramTemplate extends Model
{
    protected $fillable = [
        'slug', 'name', 'description', 'rationale', 'weeks_per_macro', 'macro_count', 'transition_weeks',
    ];

    public function blocks(): HasMany
    {
        return $this->hasMany(TemplateBlock::class)->orderBy('position');
    }

    public function days(): HasMany
    {
        return $this->hasMany(TemplateDay::class)->orderBy('weekday');
    }
}
