<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Project;
use App\Services\InvoiceSummaryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Cross-project invoicing overview. Admin-only. Everything is grouped by currency since
 * invoices carry a per-project currency and summing across currencies is meaningless.
 */
class GlobalInvoiceController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Invoice::class);

        return Inertia::render('dashboard/admin/invoices', [
            'currentMonth' => Carbon::now()->format('Y-m'),
            'currencies' => $this->currencies(),
            'history' => $this->history(),
        ]);
    }

    // per-currency money-flow for the selected month, with a row per project in each currency.
    public function summary(Request $request, InvoiceSummaryService $summary)
    {
        $this->authorize('viewAny', Invoice::class);

        $month = $summary->resolveMonth($request->query('month'));

        $groups = Project::orderBy('name')
            ->get(['id', 'uuid', 'name', 'currency'])
            ->groupBy('currency')
            ->map(function ($projects, string $currency) use ($summary, $month) {
                $ids = $projects->pluck('id')->all();

                $rows = $projects
                    ->map(fn (Project $project) => [
                        'uuid' => $project->uuid,
                        'name' => $project->name,
                        ...collect($summary->metrics([$project->id], $month))
                            ->only(['billed', 'earned', 'pending'])
                            ->all(),
                    ])
                    // drop projects with no money movement this month to avoid $0.00 bloat.
                    ->filter(fn (array $row) => $row['billed'] || $row['earned'] || $row['pending'])
                    ->values();

                return [
                    'currency' => $currency,
                    ...$summary->metrics($ids, $month),
                    'trend' => $summary->earnedTrend($ids, $month),
                    'projects' => $rows,
                ];
            })
            // hide whole currency groups that had no activity this month.
            ->filter(fn (array $group) => $group['billed'] || $group['earned'] || $group['pending'])
            ->values();

        return response()->json([
            'month' => $month->format('Y-m'),
            'groups' => $groups,
        ]);
    }

    // ------------------------------------------------------------------------------

    // currencies that have at least one invoice, for stable history column ordering.
    private function currencies(): array
    {
        return Project::whereHas('invoices')
            ->orderBy('currency')
            ->distinct()
            ->pluck('currency')
            ->all();
    }

    // every month with a payment, newest first, earned pivoted by currency.
    private function history(): array
    {
        $rows = InvoicePayment::query()
            ->join('invoices', 'invoice_payments.invoice_id', '=', 'invoices.id')
            ->join('projects', 'invoices.project_id', '=', 'projects.id')
            ->get([
                'invoice_payments.amount',
                'invoice_payments.paid_at',
                'projects.currency',
            ]);

        return $rows
            ->groupBy(fn ($row) => substr((string) $row->paid_at, 0, 7))
            ->map(function ($group, string $month) {
                return [
                    'month' => $month,
                    'label' => Carbon::createFromFormat('Y-m', $month)->format('M Y'),
                    'earned' => $group
                        ->groupBy('currency')
                        ->map(fn ($byCurrency) => (float) $byCurrency->sum('amount'))
                        ->all(),
                ];
            })
            ->sortKeysDesc()
            ->values()
            ->all();
    }
}
