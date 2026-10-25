<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MuscleGroup;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MuscleGroupController extends Controller
{
    public function index(Request $request)
    {
        // Las globales (base) + las creadas por el usuario. Nunca las de otros.
        return MuscleGroup::visibleTo(MuscleGroup::query(), $request->user()->id)
            ->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $userId = $request->user()->id;
        $data = $request->validate([
            // Único entre lo que el usuario ve: no puede repetir una base ni una suya.
            'name'  => ['required', 'string', 'max:100',
                Rule::unique('muscle_groups', 'name')->where(fn ($q) => MuscleGroup::visibleTo($q, $userId))],
            'color' => 'nullable|string|max:9',
        ]);
        return MuscleGroup::create($data + ['user_id' => $userId]);
    }
}
