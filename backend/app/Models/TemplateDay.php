<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplateDay extends Model
{
    protected $fillable = ['program_template_id', 'weekday', 'name', 'kind', 'description'];

    public function template(): BelongsTo
    {
        return $this->belongsTo(ProgramTemplate::class, 'program_template_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TemplateItem::class)->orderBy('position');
    }
}
