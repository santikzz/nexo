<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// links the person's private chat with the organization's bot. the chat is saved
// by TelegramWebhookController when the person presses Start in telegram.
class TelegramController extends Controller
{
    // a full page visit: the browser goes on to the bot with a one-time code
    public function connect(Request $request): RedirectResponse
    {
        abort_unless(Telegram::enabled(), 404);

        return redirect()->away(Telegram::linkUrl($request->user()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->telegram_chat_id === null) {
            return back();
        }

        $user->forceFill(['telegram_chat_id' => null])->save();
        AuditLog::record('user.telegram_unlinked', $user, $user->name);

        return back()->with('success', 'settings:telegram.disconnected');
    }
}
