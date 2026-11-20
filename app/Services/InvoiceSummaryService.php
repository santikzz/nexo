<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Money-flow aggregates for a set of projects in a given month. Earned is cash received
 * in the month (payments by paid_at); the rest are based on invoices issued in the month,
 * excluding cancelled. Shared by the per-project and global invoicing views.
 */
class InvoiceSummaryService
{
    public function metrics(array $projectIds, Carbon $month): array
    {
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();

        $earned = InvoicePayment::whereHas('invoice', fn ($q) => $q->whereIn('project_id', $projectIds))
            ->whereBetween('paid_at', [$start, $end])
            ->sum('amount');

        $issued = Invoice::whereIn('project_id', $projectIds)
            ->whereBetween('issued_at', [$start, $end])
            ->where('status', '!=', InvoiceStatus::Cancelled->value);

        return [
            'earned' => (float) $earned,
            'pending' => (float) (clone $issued)->sum(DB::raw('amount - paid_amount')),
            'billed' => (float) (clone $issued)->sum('amount'),
            'count' => (clone $issued)->count(),
            'unpaid' => (clone $issued)
                ->whereIn('status', [InvoiceStatus::Pending->value, InvoiceStatus::Partial->value])
                ->count(),
        ];
    }

    // earned (payments by paid_at) for the 6 months ending at $month, grouped in PHP to stay
    // database-portable. one bucket per month, oldest first, zero-filled.
    public function earnedTrend(array $projectIds, Carbon $month): array
    {
        $start = $month->copy()->subMonths(5)->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();

        $byMonth = InvoicePayment::whereHas('invoice', fn ($q) => $q->whereIn('project_id', $projectIds))
            ->whereBetween('paid_at', [$start, $end])
            ->get(['amount', 'paid_at'])
            ->groupBy(fn (InvoicePayment $payment) => $payment->paid_at->format('Y-m'))
            ->map(fn ($group) => (float) $group->sum('amount'));

        return collect(range(5, 0))->map(function (int $back) use ($month, $byMonth) {
            $m = $month->copy()->subMonths($back);

            return [
                'month' => $m->format('Y-m'),
                'label' => $m->format('M'),
                'earned' => $byMonth[$m->format('Y-m')] ?? 0,
            ];
        })->all();
    }

    // parse a 'YYYY-MM' value, falling back to the current month on missing/invalid input.
    public function resolveMonth(?string $month): Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m', (string) $month)->startOfMonth();
        } catch (\Throwable) {
            return Carbon::now()->startOfMonth();
        }
    }
}
