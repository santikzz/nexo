<?php

namespace App\Http\Controllers;

use App\Notifications\BaseNotification;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Per-user UI preferences. Small key/value store persisted on the user record so
 * client-side toggles (e.g. collapsed kanban columns) survive across devices.
 * Keys are allowlisted so the endpoint can never write arbitrary data.
 */
class PreferenceController extends Controller
{
    private const ALLOWED_KEYS = [
        'kanban_collapsed',
        'muted_notifications',
        'sidebar',
        'telegram_notifications',
    ];

    // lists of BaseNotification::KINDS
    private const KIND_KEYS = ['muted_notifications', 'telegram_notifications'];

    // a sidebar link key from resources/js/hooks/use-sidebar-links.ts ("vault", "admin.users")
    private const LINK_KEY = ['string', 'distinct', 'max:60', 'regex:/^[a-z0-9_.-]+$/'];

    public function update(Request $request)
    {
        $key = $request->input('key');

        $validated = $request->validate([
            'key' => ['required', 'string', Rule::in(self::ALLOWED_KEYS)],
            ...($key === 'sidebar' ? self::sidebarRules() : self::listRules($key)),
        ]);

        $user = $request->user();
        $preferences = $user->preferences ?? [];
        $preferences[$validated['key']] = $validated['value'];
        $user->update(['preferences' => $preferences]);

        return back();
    }

    private static function listRules(mixed $key): array
    {
        return [
            'value' => ['present', 'array'],
            'value.*' => ['string', Rule::when(in_array($key, self::KIND_KEYS, true), [Rule::in(BaseNotification::KINDS)])],
        ];
    }

    // unknown link keys are harmless: the sidebar only shows links the viewer may open
    private static function sidebarRules(): array
    {
        return [
            'value' => ['required', 'array:hidden,order'],
            'value.hidden' => ['present', 'array', 'max:50'],
            'value.hidden.*' => self::LINK_KEY,
            'value.order' => ['present', 'array', 'max:50'],
            'value.order.*' => self::LINK_KEY,
        ];
    }
}
