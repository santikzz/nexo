<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Telegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The bot's webhook: public, and only Telegram may call it. Telegram sends the
 * secret that `php artisan telegram:webhook` set in a header. The answer goes back
 * in the response body and the Bot API runs it, so this makes no outgoing call.
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        abort_unless(Telegram::enabled(), 404);

        $secret = (string) config('services.telegram.webhook_secret');
        abort_unless(hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $chat = $request->input('message.chat');
        $text = $request->input('message.text');

        // private chats only: a group would get the notifications of one person
        if (! is_array($chat) || ($chat['type'] ?? null) !== 'private' || ! is_int($chat['id'] ?? null) || ! is_string($text)) {
            return response()->noContent();
        }

        $chatId = (string) $chat['id'];
        $app = config('app.name');

        if (trim($text) === '/stop') {
            User::where('telegram_chat_id', $chatId)->each(function (User $user) {
                $user->forceFill(['telegram_chat_id' => null])->save();
                AuditLog::record('user.telegram_unlinked', $user, $user->name, actor: $user);
            });

            return $this->reply($chatId, 'Listo: este chat ya no recibe notificaciones.');
        }

        if (! preg_match('/^\/start ([A-Za-z0-9]{40})$/', trim($text), $match)) {
            return $this->reply($chatId, "Para recibir notificaciones, conecta este chat desde {$app}: Mi cuenta > Notificaciones.");
        }

        $user = Telegram::pullLinkUser($match[1]);

        if ($user === null) {
            return $this->reply($chatId, "El enlace expiró o ya se usó. Vuelve a conectar desde {$app}: Mi cuenta > Notificaciones.");
        }

        $user->forceFill(['telegram_chat_id' => $chatId])->save();
        AuditLog::record('user.telegram_linked', $user, $user->name, actor: $user);

        return $this->reply($chatId, "Listo, {$user->name}: este chat recibe tus notificaciones de {$app}. Elige cuáles en Mi cuenta > Notificaciones. Para desconectar, envía /stop.");
    }

    private function reply(string $chatId, string $text): JsonResponse
    {
        return response()->json(['method' => 'sendMessage', 'chat_id' => $chatId, 'text' => $text]);
    }
}
