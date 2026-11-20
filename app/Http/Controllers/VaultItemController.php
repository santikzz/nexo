<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Vault;
use App\Models\VaultItem;
use App\Services\VaultCrypto;
use App\Services\VaultSession;
use Illuminate\Http\Request;

/**
 * CRUD for secrets inside a vault. Content is encrypted with the vault DEK before
 * storage and never returned except through the vault show page (decrypted there).
 * Every action requires an unlocked vault and vault membership.
 */
class VaultItemController extends Controller
{
    public function __construct(
        private VaultCrypto $crypto,
        private VaultSession $session,
    ) {}

    public function store(Request $request, Vault $vault)
    {
        $this->authorize('create', [VaultItem::class, $vault]);

        $validated = $this->validateData($request);
        $dek = $this->dekFor($vault, $request->user());

        $enc = $this->crypto->encryptContent($validated['content'], $dek);
        sodium_memzero($dek);

        $vault->items()->create([
            'name' => $validated['name'],
            'encrypted_content' => $enc['ciphertext'],
            'content_nonce' => $enc['nonce'],
        ]);

        return back()->with('success', 'vault:item_created');
    }

    public function update(Request $request, VaultItem $item)
    {
        $this->authorize('update', $item);

        $validated = $this->validateData($request);
        $dek = $this->dekFor($item->vault, $request->user());

        $enc = $this->crypto->encryptContent($validated['content'], $dek);
        sodium_memzero($dek);

        $item->update([
            'name' => $validated['name'],
            'encrypted_content' => $enc['ciphertext'],
            'content_nonce' => $enc['nonce'],
        ]);

        return back()->with('success', 'vault:item_updated');
    }

    public function destroy(VaultItem $item)
    {
        $this->authorize('delete', $item);

        $item->delete();

        return back()->with('success', 'vault:item_deleted');
    }

    // ------------------------------------------------------------------------------

    private function dekFor(Vault $vault, User $user): string
    {
        return $this->crypto->unwrapDek(
            $vault->wrappedDekFor($user),
            $user->vault_public_key,
            $this->session->privateKey(),
        );
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:20000'],
        ]);
    }
}
