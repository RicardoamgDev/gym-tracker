<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MuscleGroup extends Model
{
    protected $fillable = ['user_id', 'name', 'color'];

    public function exercises(): HasMany
    {
        return $this->hasMany(Exercise::class);
    }

    /**
     * Restringe una consulta a las categorías que ve un usuario: las globales
     * (user_id = null) y las suyas. Agrupado entre paréntesis para poder
     * combinarlo con otros where (también en reglas de validación).
     */
    public static function visibleTo($query, int $userId)
    {
        return $query->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $userId));
    }
}
