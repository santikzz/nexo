<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Http\Traits\HasTableFilters;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Project;
use App\Models\Task;
use App\Services\InvoiceSummaryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Per-project invoicing. Admin-only (InvoicePolicy). Each invoice tracks a billed
 * amount, a cached paid_amount, and the individual payments behind it; the status
 * (pending/partial/paid) is derived from those amounts, with cancelled set manually.
 */
class InvoiceController extends Controller
{
    use HasTableFilters;

    public function index(Request $request, Project $project)
    {
        $this->authorize('viewAny', Invoice::class);

        $query = $project->invoices()->getQuery();

        $query = $this->applySearch($query, $request, ['ref', 'title', 'description', 'notes']);
        $query = $this->applyStatusFilter($query, $request);
        $query = $this->applySorting($query, $request, ['issued_at', 'status', 'amount', 'paid_amount'], 'issued_at');

        $params = $this->getPaginationParams($request);
        $query->with('payments');
        $invoices = $query->paginate($params['per_page'])->withQueryString()
            ->through(fn (Invoice $invoice) => $this->present($invoice, withPayments: true));

        return Inertia::render('dashboard/projects/invoices/index', [
            'project' => $this->presentProject($project),
            'invoices' => $invoices,
            'filters' => $this->getFilterValues($request, ['search', 'status', 'sort', 'direction', 'per_page']),
            'statuses' => InvoiceStatus::values(),
            'projectTasks' => $this->projectTasks($project),
        ]);
    }

    // monthly money-flow summary for the header card, scoped to this project.
    public function summary(Request $request, Project $project, InvoiceSummaryService $summary)
    {
        $this->authorize('viewAny', Invoice::class);

        $month = $summary->resolveMonth($request->query('month'));

        return response()->json([
            'month' => $month->format('Y-m'),
            'currency' => $project->currency,
            ...$summary->metrics([$project->id], $month),
            'trend' => $summary->earnedTrend([$project->id], $month),
        ]);
    }

    // live preview for the export dialog: matching rows + totals as JSON, no file.
    public function exportPreview(Request $request, Project $project)
    {
        $this->authorize('viewAny', Invoice::class);

        $validated = $this->validateExport($request);
        [$rows, $totals] = $this->collectExport($project, $validated);

        return response()->json([
            'currency' => $project->currency,
            'count' => $rows->count(),
            'totals' => ['billed' => $totals['amount'], 'paid' => $totals['paid'], 'pending' => $totals['pending']],
            'invoices' => $rows->take(50)->values(),
        ]);
    }

    // streamed PDF report of this project's invoices, filtered by the export dialog.
    public function export(Request $request, Project $project)
    {
        $this->authorize('viewAny', Invoice::class);

        $validated = $this->validateExport($request);
        $t = $this->translations($validated['locale'] ?? 'en');
        [$rows, $totals] = $this->collectExport($project, $validated, $t);

        $pdf = Pdf::loadView('pdf.invoices', [
            'appName' => config('app.name'),
            'project' => $project->name,
            'currency' => $project->currency,
            'invoices' => $rows,
            'totals' => $totals,
            'summary' => ! empty($validated['summary'])
                ? ['billed' => $totals['amount'], 'paid' => $totals['paid'], 'pending' => $totals['pending']]
                : null,
            'generatedAt' => now()->format('M j, Y'),
            'range' => $this->exportRange($validated['from'] ?? null, $validated['to'] ?? null),
            'title' => $t['invoices']['export_title'],
            'labels' => $this->exportLabels($t),
        ]);

        $filename = Str::slug($project->name).'-invoices-'.now()->format('Y-m-d').'.pdf';

        return $pdf->download($filename);
    }

    private function validateExport(Request $request): array
    {
        return $request->validate([
            'statuses' => ['nullable', 'array'],
            'statuses.*' => [Rule::in(InvoiceStatus::values())],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'summary' => ['nullable', 'boolean'],
            'locale' => ['nullable', Rule::in(['en', 'es'])],
        ]);
    }

    // shared filtered rows + totals for both the PDF and the live preview. an empty
    // status/date filter means "everything". $t is optional: only the PDF localizes labels.
    private function collectExport(Project $project, array $validated, ?array $t = null): array
    {
        $t ??= $this->translations($validated['locale'] ?? 'en');

        $invoices = $project->invoices()
            ->when($validated['statuses'] ?? [], fn ($q, $statuses) => $q->whereIn('status', $statuses))
            ->when($validated['from'] ?? null, fn ($q, $from) => $q->whereDate('issued_at', '>=', $from))
            ->when($validated['to'] ?? null, fn ($q, $to) => $q->whereDate('issued_at', '<=', $to))
            ->orderByDesc('issued_at')
            ->get();

        $rows = $invoices->map(fn (Invoice $invoice) => [
            'ref' => $invoice->ref,
            'title' => $invoice->title,
            'issued_at' => $invoice->issued_at?->format('M j, Y'),
            'amount' => (float) $invoice->amount,
            'paid_amount' => (float) $invoice->paid_amount,
            'pending' => max((float) $invoice->amount - (float) $invoice->paid_amount, 0),
            'status' => $invoice->status->value,
            'status_label' => $t['invoices']["status_{$invoice->status->value}"] ?? $invoice->status->value,
        ]);

        $totals = [
            'amount' => (float) $invoices->sum('amount'),
            'paid' => (float) $invoices->sum('paid_amount'),
            'pending' => $rows->sum('pending'),
        ];

        return [$rows, $totals];
    }

    public function store(Request $request, Project $project)
    {
        $this->authorize('create', Invoice::class);

        $validated = $this->validateData($request);

        $invoice = $project->invoices()->create([
            'title' => $validated['title'],
            'amount' => $validated['amount'],
            'issued_at' => $validated['issued_at'],
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'task_refs' => $validated['task_refs'] ?? [],
            'status' => $validated['status'] ?? InvoiceStatus::Pending->value,
        ]);
        // a brand new invoice has no payments; keep the chosen status as-is.
        $invoice->recalc(deriveStatus: false);

        return back()->with('success', 'invoice.created');
    }

    public function update(Request $request, Project $project, Invoice $invoice)
    {
        $this->authorize('update', $invoice);

        $validated = $this->validateData($request);

        $invoice->fill([
            'title' => $validated['title'],
            'amount' => $validated['amount'],
            'issued_at' => $validated['issued_at'],
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'task_refs' => $validated['task_refs'] ?? [],
            'status' => $validated['status'] ?? $invoice->status->value,
        ]);
        $invoice->save();
        // respect the admin's chosen status; only refresh the cached paid_amount.
        $invoice->recalc(deriveStatus: false);

        return back()->with('success', 'invoice.updated');
    }

    public function destroy(Project $project, Invoice $invoice)
    {
        $this->authorize('delete', $invoice);

        $invoice->delete();

        return back()->with('success', 'invoice.deleted');
    }

    public function storePayment(Request $request, Project $project, Invoice $invoice)
    {
        $this->authorize('update', $invoice);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'paid_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $invoice->payments()->create($validated);

        return back()->with('success', 'invoice.payment_added');
    }

    public function destroyPayment(Project $project, Invoice $invoice, InvoicePayment $payment)
    {
        $this->authorize('update', $invoice);

        abort_unless($payment->invoice_id === $invoice->id, 404);

        $payment->delete();

        return back()->with('success', 'invoice.payment_deleted');
    }

    // ------------------------------------------------------------------------------

    private function exportRange(?string $from, ?string $to): ?string
    {
        if (! $from && ! $to) {
            return null;
        }

        $fmt = fn (?string $d) => $d ? Carbon::parse($d)->format('M j, Y') : '…';

        return $fmt($from).' — '.$fmt($to);
    }

    private function exportLabels(array $t): array
    {
        $inv = $t['invoices'];

        return [
            'ref' => $inv['ref'],
            'date' => $inv['date'],
            'title' => $inv['title'],
            'amount' => $inv['amount'],
            'paid' => $inv['paid_amount'],
            'pending' => $inv['pending'],
            'billed' => $inv['billed'],
            'status' => $t['common']['status'],
            'total' => $inv['export_total'],
            'empty' => $inv['export_empty'],
        ];
    }

    // load the frontend locale bundle so the PDF matches the app's translations.
    private function translations(string $locale): array
    {
        $path = resource_path("js/locales/{$locale}.json");

        return json_decode(file_get_contents($path), true) ?? [];
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'issued_at' => ['required', 'date'],
            'status' => ['nullable', Rule::in(InvoiceStatus::values())],
            'description' => ['nullable', 'string', 'max:50000'],
            'notes' => ['nullable', 'string', 'max:50000'],
            'task_refs' => ['nullable', 'array'],
            'task_refs.*' => ['string', 'max:50'],
        ]);
    }

    // task refs + titles for the form's reference picker and detail linking.
    private function projectTasks(Project $project): array
    {
        return $project->tasks()
            ->orderByDesc('id')
            ->get(['uuid', 'ref', 'title'])
            ->map(fn (Task $task) => [
                'uuid' => $task->uuid,
                'ref' => $task->ref,
                'title' => $task->title,
            ])
            ->all();
    }

    private function presentProject(Project $project): array
    {
        return [
            'uuid' => $project->uuid,
            'name' => $project->name,
            'currency' => $project->currency,
        ];
    }

    private function present(Invoice $invoice, bool $withPayments = false): array
    {
        $data = [
            'id' => $invoice->id,
            'uuid' => $invoice->uuid,
            'ref' => $invoice->ref,
            'title' => $invoice->title,
            'amount' => $invoice->amount,
            'paid_amount' => $invoice->paid_amount,
            'status' => $invoice->status->value,
            'issued_at' => $invoice->issued_at?->toDateString(),
            'description' => $invoice->description,
            'notes' => $invoice->notes,
            'task_refs' => $invoice->task_refs ?? [],
            'created_at' => $invoice->created_at,
        ];

        if ($withPayments) {
            $data['payments'] = $invoice->payments
                ->sortByDesc('paid_at')
                ->values()
                ->map(fn (InvoicePayment $payment) => [
                    'id' => $payment->id,
                    'amount' => $payment->amount,
                    'paid_at' => $payment->paid_at?->toDateString(),
                    'note' => $payment->note,
                ]);
        }

        return $data;
    }
}
