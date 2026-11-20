<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GoalMeasurementController extends Controller
{
    public function store(Request $request, Project $project, Goal $goal)
    {
        $this->authorize('update', $goal);

        $validated = $request->validate([
            'value' => ['required', 'numeric', 'between:-99999999999999.99,99999999999999.99'],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($goal, $validated, $request) {
            $goal->measurements()->create([
                ...$validated,
                'recorded_by' => $request->user()->id,
                'recorded_at' => now(),
            ]);
            $goal->update(['current_value' => $validated['value']]);
        });

        return back()->with('success', 'goal.measurement_created');
    }
}
