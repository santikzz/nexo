<?php

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Project;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->project = Project::factory()->create(['currency' => 'EUR']);
    $this->project->users()->sync([$this->member->id]);
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get("/dashboard/projects/{$this->project->uuid}/invoices")->assertRedirect('/login');
});

test('non-admins cannot view invoices even on their own project', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/invoices")
        ->assertForbidden();
});

test('admins can view invoices', function () {
    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->project->uuid}/invoices")
        ->assertOk();
});

test('members cannot create an invoice', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/invoices", [
            'title' => 'Nope',
            'amount' => 100,
            'issued_at' => '2026-06-01',
        ])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// pdf export
// ---------------------------------------------------------------------------

test('admins can export invoices as a pdf', function () {
    Invoice::factory()->create(['project_id' => $this->project->id, 'status' => 'paid']);

    $res = $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->project->uuid}/invoices/export?statuses[]=paid&summary=1");

    $res->assertOk();
    expect($res->headers->get('content-type'))->toContain('application/pdf');
});

test('non-admins cannot export invoices', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/invoices/export")
        ->assertForbidden();
});

test('export preview returns matching count and totals as json', function () {
    Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 1000, 'paid_amount' => 400, 'status' => 'partial']);
    Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 500, 'paid_amount' => 500, 'status' => 'paid']);

    $this->actingAs($this->admin)
        ->getJson("/dashboard/projects/{$this->project->uuid}/invoices/export-preview")
        ->assertOk()
        ->assertJson([
            'count' => 2,
            'currency' => 'EUR',
            'totals' => ['billed' => 1500, 'paid' => 900, 'pending' => 600],
        ]);
});

test('export preview is filtered by status', function () {
    Invoice::factory()->create(['project_id' => $this->project->id, 'status' => 'paid']);
    Invoice::factory()->create(['project_id' => $this->project->id, 'status' => 'pending']);

    $this->actingAs($this->admin)
        ->getJson("/dashboard/projects/{$this->project->uuid}/invoices/export-preview?statuses[]=paid")
        ->assertOk()
        ->assertJsonPath('count', 1);
});

test('export rejects an invalid status filter', function () {
    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->project->uuid}/invoices/export?statuses[]=bogus")
        ->assertSessionHasErrors('statuses.0');
});

// ---------------------------------------------------------------------------
// create + validation
// ---------------------------------------------------------------------------

test('admins can create an invoice with task refs', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->project->uuid}/invoices", [
            'title' => 'Milestone 1',
            'amount' => 1500,
            'issued_at' => '2026-06-01',
            'description' => 'First milestone',
            'task_refs' => ['100001', '100002'],
        ])
        ->assertRedirect();

    $invoice = Invoice::where('title', 'Milestone 1')->first();
    expect($invoice)->not->toBeNull();
    expect($invoice->project_id)->toBe($this->project->id);
    expect($invoice->status->value)->toBe('pending');
    expect((float) $invoice->paid_amount)->toBe(0.0);
    expect($invoice->task_refs)->toBe(['100001', '100002']);
});

test('an invoice receives a ref on creation', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id]);

    expect($invoice->ref)->toMatch('/^\d+$/');
});

test('store validates required fields', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->project->uuid}/invoices", [
            'title' => '',
            'amount' => 'abc',
            'issued_at' => 'not-a-date',
        ])
        ->assertSessionHasErrors(['title', 'amount', 'issued_at']);
});

// ---------------------------------------------------------------------------
// status derivation from payments
// ---------------------------------------------------------------------------

test('recording a partial payment marks the invoice partial', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 1000]);

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->project->uuid}/invoices/{$invoice->uuid}/payments", [
            'amount' => 400,
            'paid_at' => '2026-06-02',
        ])
        ->assertRedirect();

    $invoice->refresh();
    expect((float) $invoice->paid_amount)->toBe(400.0);
    expect($invoice->status->value)->toBe('partial');
});

test('fully paying an invoice marks it paid', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 1000]);

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->project->uuid}/invoices/{$invoice->uuid}/payments", [
            'amount' => 1000,
            'paid_at' => '2026-06-02',
        ]);

    expect($invoice->fresh()->status->value)->toBe('paid');
});

test('deleting a payment recalculates the invoice back to pending', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 1000]);
    $payment = InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 500]);

    expect($invoice->fresh()->status->value)->toBe('partial');

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->project->uuid}/invoices/{$invoice->uuid}/payments/{$payment->id}")
        ->assertRedirect();

    $invoice->refresh();
    expect((float) $invoice->paid_amount)->toBe(0.0);
    expect($invoice->status->value)->toBe('pending');
});

test('admins can override the status on the form', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 1000]);

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/invoices/{$invoice->uuid}", [
            'title' => $invoice->title,
            'amount' => 1000,
            'issued_at' => '2026-06-01',
            'status' => 'paid',
        ])
        ->assertRedirect();

    // chosen status sticks even though no payments were recorded.
    expect($invoice->fresh()->status->value)->toBe('paid');
});

test('cancelling an invoice keeps its status despite payments', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 1000]);
    InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 1000]);

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/invoices/{$invoice->uuid}", [
            'title' => $invoice->title,
            'amount' => 1000,
            'issued_at' => '2026-06-01',
            'status' => 'cancelled',
        ])
        ->assertRedirect();

    expect($invoice->fresh()->status->value)->toBe('cancelled');
});

// ---------------------------------------------------------------------------
// scoping + delete
// ---------------------------------------------------------------------------

test('payments from another invoice cannot be deleted through this invoice', function () {
    $invoiceA = Invoice::factory()->create(['project_id' => $this->project->id]);
    $invoiceB = Invoice::factory()->create(['project_id' => $this->project->id]);
    $payment = InvoicePayment::factory()->create(['invoice_id' => $invoiceB->id]);

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->project->uuid}/invoices/{$invoiceA->uuid}/payments/{$payment->id}")
        ->assertNotFound();

    expect(InvoicePayment::find($payment->id))->not->toBeNull();
});

test('admins can delete an invoice and its payments', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id]);
    $payment = InvoicePayment::factory()->create(['invoice_id' => $invoice->id]);

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->project->uuid}/invoices/{$invoice->uuid}")
        ->assertRedirect();

    expect(Invoice::find($invoice->id))->toBeNull();
    expect(InvoicePayment::find($payment->id))->toBeNull();
});

// ---------------------------------------------------------------------------
// monthly summary
// ---------------------------------------------------------------------------

test('guests cannot read the summary', function () {
    $this->get("/dashboard/projects/{$this->project->uuid}/invoices/summary")->assertRedirect('/login');
});

test('non-admins cannot read the summary', function () {
    $this->actingAs($this->member)
        ->getJson("/dashboard/projects/{$this->project->uuid}/invoices/summary")
        ->assertForbidden();
});

test('earned counts only payments received in the month', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 2000, 'issued_at' => '2026-06-01']);
    InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 300, 'paid_at' => '2026-06-10']);
    InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 200, 'paid_at' => '2026-05-10']);

    $res = $this->actingAs($this->admin)->getJson("/dashboard/projects/{$this->project->uuid}/invoices/summary?month=2026-06");

    $res->assertOk();
    expect((float) $res->json('earned'))->toBe(300.0);
});

test('issued metrics exclude cancelled and other months', function () {
    Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 1000, 'issued_at' => '2026-06-05']);

    $paid = Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 800, 'issued_at' => '2026-06-06']);
    InvoicePayment::factory()->create(['invoice_id' => $paid->id, 'amount' => 800, 'paid_at' => '2026-06-07']);

    Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 500, 'issued_at' => '2026-06-08', 'status' => 'cancelled']);
    Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 999, 'issued_at' => '2026-07-01']);

    $res = $this->actingAs($this->admin)->getJson("/dashboard/projects/{$this->project->uuid}/invoices/summary?month=2026-06");

    $res->assertOk();
    expect((float) $res->json('billed'))->toBe(1800.0);
    expect((float) $res->json('pending'))->toBe(1000.0);
    expect($res->json('count'))->toBe(2);
    expect($res->json('unpaid'))->toBe(1);
    expect((float) $res->json('earned'))->toBe(800.0);
});

test('summary falls back to the current month on invalid input', function () {
    $res = $this->actingAs($this->admin)->getJson("/dashboard/projects/{$this->project->uuid}/invoices/summary?month=garbage");

    $res->assertOk();
    expect($res->json('month'))->toBe(now()->format('Y-m'));
});

test('summary is scoped to the project', function () {
    $other = Project::factory()->create();
    $invoice = Invoice::factory()->create(['project_id' => $other->id, 'amount' => 5000, 'issued_at' => '2026-06-01']);
    InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 5000, 'paid_at' => '2026-06-02']);

    $res = $this->actingAs($this->admin)->getJson("/dashboard/projects/{$this->project->uuid}/invoices/summary?month=2026-06");

    $res->assertOk();
    expect((float) $res->json('earned'))->toBe(0.0);
    expect((float) $res->json('billed'))->toBe(0.0);
    expect($res->json('count'))->toBe(0);
});

test('trend spans the six months ending at the selected month', function () {
    $res = $this->actingAs($this->admin)->getJson("/dashboard/projects/{$this->project->uuid}/invoices/summary?month=2026-06");

    $trend = $res->assertOk()->json('trend');
    expect($trend)->toHaveCount(6);
    expect($trend[0]['month'])->toBe('2026-01');
    expect($trend[5]['month'])->toBe('2026-06');
});

test('trend buckets earned by payment month and ignores out-of-window payments', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'amount' => 5000, 'issued_at' => '2026-01-01']);
    InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 100, 'paid_at' => '2026-04-15']);
    InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 250, 'paid_at' => '2026-06-20']);
    InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 999, 'paid_at' => '2025-12-31']);

    $trend = $this->actingAs($this->admin)
        ->getJson("/dashboard/projects/{$this->project->uuid}/invoices/summary?month=2026-06")
        ->assertOk()
        ->json('trend');

    $byMonth = collect($trend)->keyBy('month');
    expect((float) $byMonth['2026-04']['earned'])->toBe(100.0);
    expect((float) $byMonth['2026-06']['earned'])->toBe(250.0);
    expect((float) $byMonth['2026-02']['earned'])->toBe(0.0);
    expect((float) collect($trend)->sum('earned'))->toBe(350.0);
});
