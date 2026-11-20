<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Invoice;
use App\Models\User;

/**
 * Invoicing is admin-only. Members and guests never see project finances.
 */
class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows(Permission::AdminInvoices);
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->allows(Permission::AdminInvoices);
    }

    public function create(User $user): bool
    {
        return $user->allows(Permission::AdminInvoices);
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $user->allows(Permission::AdminInvoices);
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $user->allows(Permission::AdminInvoices);
    }
}
