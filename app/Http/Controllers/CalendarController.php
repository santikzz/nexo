<?php

namespace App\Http\Controllers;

use App\Models\GoogleCalendarConnection;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CalendarController extends Controller
{
    public function index(Request $request)
    {
        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->first();

        return Inertia::render('dashboard/calendar/index', [
            'googleConnection' => $connection ? [
                'email' => $connection->google_email,
                'status' => $connection->status,
                'last_synced_at' => $connection->last_synced_at,
            ] : null,
        ]);
    }
}
