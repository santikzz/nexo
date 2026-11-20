<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Settings;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingsController extends Controller
{
    public function index()
    {
        return Inertia::render('dashboard/admin/general', [
            'settings' => [
                'auto_archive_tasks_after' => (int) setting('auto_archive_tasks_after', 30),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'auto_archive_tasks_after' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        Settings::set('auto_archive_tasks_after', $validated['auto_archive_tasks_after'], 'integer');

        AuditLog::record('settings.updated', null, 'general', $validated);

        return back()->with('success', 'settings.saved');
    }
}
