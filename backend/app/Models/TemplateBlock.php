<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TemplateBlock extends Model
{
    protected $fillable = ['program_template_id', 'position', 'name', 'goal', 'note', 'weeks', 'deload_week'];
}
