<?php

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->usd = Project::factory()->create(['currency' => 'USD', 'name' => 'Alpha']);
    $this->eur = Project::factory()->create(['currency' => 'EUR', 'name' => 'Beta']);
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get('/dashboard/admin/invoices')->assertRedirect('/login');
    $this->get('/dashboard/admin/invoices/summary')->assertRedirect('/login');
});

test('non-admins cannot reach the global invoicing page', function () {
    $this->actingAs($this->member)->get('/dashboard/admin/invoices')->assertForbidden();
    $this->actingAs($this->member)->getJson('/dashboard/admin/invoices/summary')->assertForbidden();
});

test('admins can view the global invoicing page', function () {
    $this->actingAs($this->admin)
        ->get('/dashboard/admin/invoices')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard/admin/invoices'));
});

// ---------------------------------------------------------------------------
// summary grouped by currency
// ---------------------------------------------------------------------------

test('summary groups money by currency', function () {
    $a = Invoice::factory()->create(['project_id' => $this->usd->id, 'amount' => 1000, 'issued_at' => '2026-06-01']);
    InvoicePayment::factory()->create(['invoice_id' => $a->id, 'amount' => 400, 'paid_at' => '2026-06-05']);

    $b = Invoice::factory()->create(['project_id' => $this->eur->id, 'amount' => 500, 'issued_at' => '2026-06-02']);
    InvoicePayment::factory()->create(['invoice_id' => $b->id, 'amount' => 500, 'paid_at' => '2026-06-03']);

    $groups = collect(
        $this->actingAs($this->admin)
            ->getJson('/dashboard/admin/invoices/summary?month=2026-06')
            ->assertOk()
            ->json('groups')
    )->keyBy('currency');

    expect((float) $groups['USD']['earned'])->toBe(400.0);
    expect((float) $groups['USD']['billed'])->toBe(1000.0);
    expect((float) $groups['USD']['pending'])->toBe(600.0);
    expect($groups['USD']['unpaid'])->toBe(1);

    expect((float) $groups['EUR']['earned'])->toBe(500.0);
    expect((float) $groups['EUR']['pending'])->toBe(0.0);
    expect($groups['EUR']['unpaid'])->toBe(0);
});

test('each currency group lists its projects with per-project totals', function () {
    $a = Invoice::factory()->create(['project_id' => $this->usd->id, 'amount' => 1000, 'issued_at' => '2026-06-01']);
    InvoicePayment::factory()->create(['invoice_id' => $a->id, 'amount' => 400, 'paid_at' => '2026-06-05']);

    $groups = collect(
        $this->actingAs($this->admin)
            ->getJson('/dashboard/admin/invoices/summary?month=2026-06')
            ->assertOk()
            ->json('groups')
    )->keyBy('currency');

    $project = collect($groups['USD']['projects'])->firstWhere('uuid', $this->usd->uuid);
    expect($project)->not->toBeNull();
    expect((float) $project['billed'])->toBe(1000.0);
    expect((float) $project['earned'])->toBe(400.0);
    expect((float) $project['pending'])->toBe(600.0);
});

test('projects and currency groups with no money movement are hidden', function () {
    $a = Invoice::factory()->create(['project_id' => $this->usd->id, 'amount' => 1000, 'issued_at' => '2026-06-01']);
    InvoicePayment::factory()->create(['invoice_id' => $a->id, 'amount' => 400, 'paid_at' => '2026-06-05']);

    // second USD project with no activity this month, plus the whole EUR group idle.
    Project::factory()->create(['currency' => 'USD', 'name' => 'Gamma']);

    $groups = collect(
        $this->actingAs($this->admin)
            ->getJson('/dashboard/admin/invoices/summary?month=2026-06')
            ->assertOk()
            ->json('groups')
    )->keyBy('currency');

    expect($groups)->toHaveKey('USD');
    expect($groups)->not->toHaveKey('EUR');

    $projects = collect($groups['USD']['projects']);
    expect($projects)->toHaveCount(1);
    expect($projects->firstWhere('uuid', $this->usd->uuid))->not->toBeNull();
});

test('summary falls back to the current month on invalid input', function () {
    $res = $this->actingAs($this->admin)->getJson('/dashboard/admin/invoices/summary?month=garbage');

    $res->assertOk();
    expect($res->json('month'))->toBe(now()->format('Y-m'));
});

// ---------------------------------------------------------------------------
// history pivot
// ---------------------------------------------------------------------------

test('history pivots earned by month and currency, newest first', function () {
    $a = Invoice::factory()->create(['project_id' => $this->usd->id, 'amount' => 1000, 'issued_at' => '2026-05-01']);
    InvoicePayment::factory()->create(['invoice_id' => $a->id, 'amount' => 400, 'paid_at' => '2026-06-05']);
    InvoicePayment::factory()->create(['invoice_id' => $a->id, 'amount' => 100, 'paid_at' => '2026-05-10']);

    $b = Invoice::factory()->create(['project_id' => $this->eur->id, 'amount' => 500, 'issued_at' => '2026-06-01']);
    InvoicePayment::factory()->create(['invoice_id' => $b->id, 'amount' => 500, 'paid_at' => '2026-06-03']);

    $this->actingAs($this->admin)
        ->get('/dashboard/admin/invoices')
        ->assertInertia(fn (Assert $page) => $page
            ->where('currencies', ['EUR', 'USD'])
            ->has('history', 2)
            ->where('history.0.month', '2026-06')
            ->where('history.0.earned.USD', 400)
            ->where('history.0.earned.EUR', 500)
            ->where('history.1.month', '2026-05')
            ->where('history.1.earned.USD', 100)
        );
});
