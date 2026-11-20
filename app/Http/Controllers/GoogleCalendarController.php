<?php

namespace App\Http\Controllers;

use App\Jobs\Calendar\SyncGoogleCalendar;
use App\Models\GoogleCalendarConnection;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;

/**
 * Per-user Google Calendar binding. Separate from the login OAuth flow: asks
 * for the calendar scope with offline access so we hold a refresh token, stored
 * encrypted on the user's GoogleCalendarConnection.
 */
class GoogleCalendarController extends Controller
{
    public function connect()
    {
        return Socialite::driver('google')
            ->scopes(['https://www.googleapis.com/auth/calendar'])
            ->with(['access_type' => 'offline', 'prompt' => 'consent'])
            ->redirectUrl(config('services.google.calendar_redirect'))
            ->redirect();
    }

    public function callback(Request $request)
    {
        try {
            $googleUser = Socialite::driver('google')
                ->redirectUrl(config('services.google.calendar_redirect'))
                ->user();
        } catch (Exception $e) {
            Log::error('Google Calendar connect error: '.$e->getMessage());

            return redirect()->route('calendar.index')->with('error', 'calendar:google_connect_failed');
        }

        GoogleCalendarConnection::updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'google_account_id' => $googleUser->getId(),
                'google_email' => $googleUser->getEmail(),
                'access_token' => $googleUser->token,
                'refresh_token' => $googleUser->refreshToken,
                'token_expires_at' => now()->addSeconds($googleUser->expiresIn ?? 3600),
                'sync_token' => null,
                'connected_at' => now(),
                'status' => GoogleCalendarConnection::STATUS_ACTIVE,
            ],
        );

        SyncGoogleCalendar::dispatch($request->user()->id);

        return redirect()->route('calendar.index')->with('success', 'calendar:google_connected');
    }

    public function syncNow(Request $request)
    {
        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->first();

        abort_unless($connection?->isActive(), 404);

        SyncGoogleCalendar::dispatch($request->user()->id);

        return back()->with('success', 'calendar:google_sync_started');
    }

    public function disconnect(Request $request)
    {
        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->first();

        if (! $connection) {
            return back();
        }

        // best-effort revoke; the connection is removed regardless
        try {
            Http::asForm()->post('https://oauth2.googleapis.com/revoke', [
                'token' => $connection->refresh_token ?? $connection->access_token,
            ]);
        } catch (Exception $e) {
            Log::warning('Google token revoke failed: '.$e->getMessage());
        }

        $connection->delete();

        // keep local copies but forget their google linkage
        $request->user()->calendarEvents()->update([
            'google_event_id' => null,
            'google_etag' => null,
            'google_updated_at' => null,
            'synced_at' => null,
        ]);

        return back()->with('success', 'calendar:google_disconnected');
    }
}
