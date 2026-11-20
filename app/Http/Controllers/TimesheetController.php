<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\ManualTimeEntry;
use App\Models\TimesheetSnapshot;
use App\Models\User;
use App\Services\TimesheetCalculator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;

/**
 * Worked-time summaries (timesheet). The current month is computed live from
 * time_entries; closed months are read from immutable timesheet_snapshots.
 *
 * Visibility:
 *  - "My hours" (/dashboard/timesheet, timesheet.view): the viewer's own row
 *    only, every project, never a rate or a cost.
 *  - administration (/dashboard/admin/timesheets, admin.timesheets): every team
 *    member. Rates and costs only reach the response with admin.invoices.
 */
class TimesheetController extends Controller
{
    public function __construct(private TimesheetCalculator $calculator) {}

    public function index(Request $request)
    {
        abort_unless($request->user()->allows(Permission::TimesheetView), 403);

        return $this->render($request, everyone: false);
    }

    public function admin(Request $request)
    {
        return $this->render($request, everyone: true);
    }

    private function render(Request $request, bool $everyone)
    {
        $viewer = $request->user();
        $withPricing = $everyone && $viewer->allows(Permission::AdminInvoices);

        $current = Carbon::now()->startOfMonth();
        $periods = $this->availablePeriods();
        $month = $this->resolveHistoryMonth($request, $periods);

        return Inertia::render('dashboard/timesheet/index', [
            'scope' => $everyone ? 'all' : 'mine',
            'live' => $this->liveSummaries($viewer, $current, $everyone, $withPricing),
            'history' => $month ? $this->snapshotSummaries($viewer, $month, $everyone, $withPricing) : [],
            'month' => $month,
            'periods' => $periods,
            'currentMonth' => $current->format('Y-m'),
            'canViewPricing' => $withPricing,
            'myEntries' => $everyone ? [] : $this->myEntries($viewer, $current),
        ]);
    }

    // the viewer's own task-less entries for the running month, managed from this page.
    private function myEntries(User $viewer, Carbon $month): array
    {
        return $viewer->manualTimeEntries()
            ->whereBetween('spent_on', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->orderByDesc('spent_on')
            ->get()
            ->map(fn (ManualTimeEntry $entry) => [
                'uuid' => $entry->uuid,
                'minutes' => $entry->minutes,
                'spent_on' => $entry->spent_on->toDateString(),
                'description' => $entry->description,
            ])
            ->all();
    }

    public function storeEntry(Request $request)
    {
        $viewer = $request->user();
        abort_unless($viewer->allows(Permission::TimesheetView), 403);

        $data = $request->validate([
            'minutes' => 'required|integer|min:1',
            'spent_on' => 'required|date|before_or_equal:today',
            'description' => 'required|string|max:255',
        ]);

        $viewer->manualTimeEntries()->create($data);

        return back();
    }

    public function destroyEntry(Request $request, ManualTimeEntry $entry)
    {
        $viewer = $request->user();
        abort_unless($entry->user_id === $viewer->id, 403);

        $entry->delete();

        return back();
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();
        $permission = $viewer->is($user) ? Permission::TimesheetView : Permission::AdminTimesheets;
        abort_unless($viewer->allows($permission), 403);

        $withPricing = $viewer->allows(Permission::AdminInvoices);

        $month = (string) $request->query('month');
        $currentMonth = Carbon::now()->format('Y-m');

        if ($month === '' || $month === $currentMonth) {
            $details = $this->calculator->detail($user, Carbon::now()->startOfMonth(), null, true);
            $rate = $user->price_per_hour !== null ? (float) $user->price_per_hour : null;
            $currency = $user->currency;
        } else {
            $snapshot = TimesheetSnapshot::where('user_id', $user->id)
                ->where('period', $this->periodDate($month))
                ->first();

            $details = $snapshot?->details ?? ['tasks' => [], 'projects' => [], 'manual' => []];
            $rate = $snapshot && $snapshot->price_per_hour !== null ? (float) $snapshot->price_per_hour : null;
            $currency = $snapshot?->currency;
        }

        return response()->json($this->presentDetail($details, $withPricing ? $rate : null, $currency));
    }

    // ------------------------------------------------------------------------------

    private function liveSummaries(User $viewer, Carbon $month, bool $everyone, bool $withPricing): array
    {
        $users = $everyone ? $this->team() : collect([$viewer]);

        return $users
            ->map(function (User $user) use ($month, $withPricing) {
                $summary = $this->calculator->summary($user, $month, null, true);

                return $this->presentSummary(
                    $user->uuid,
                    $user->name,
                    $user->avatar,
                    $summary['estimated_hours'],
                    $summary['actual_minutes'],
                    $withPricing,
                    $user->price_per_hour !== null ? (float) $user->price_per_hour : null,
                    $user->currency,
                );
            })
            ->values()
            ->all();
    }

    private function snapshotSummaries(User $viewer, string $month, bool $everyone, bool $withPricing): array
    {
        return TimesheetSnapshot::where('period', $this->periodDate($month))
            ->when(! $everyone, fn ($query) => $query->where('user_id', $viewer->id))
            ->with('user')
            ->orderBy('user_name')
            ->get()
            ->map(fn (TimesheetSnapshot $snapshot) => $this->presentSummary(
                // detail lookups bind by user uuid; fall back to the snapshot uuid
                // for deleted users (row still renders, detail is empty).
                $snapshot->user?->uuid ?? $snapshot->uuid,
                $snapshot->user_name,
                mediaUrl($snapshot->user_avatar),
                (float) $snapshot->estimated_hours,
                $snapshot->actual_minutes,
                $withPricing,
                $snapshot->price_per_hour !== null ? (float) $snapshot->price_per_hour : null,
                $snapshot->currency,
                $snapshot->total_cost !== null ? (float) $snapshot->total_cost : null,
            ))
            ->values()
            ->all();
    }

    // everyone who works on projects: accepted users with a role, minus clients.
    private function team(): Collection
    {
        return User::query()
            ->whereNotNull('accepted_at')
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => $user->roles->isNotEmpty() && ! $user->isClient())
            ->values();
    }

    // single place that decides whether pricing leaves the backend.
    private function presentSummary(
        string $uuid,
        string $name,
        ?string $avatar,
        float $estimatedHours,
        int $actualMinutes,
        bool $withPricing,
        ?float $rate = null,
        ?string $currency = null,
        ?float $totalCost = null,
    ): array {
        $row = [
            'uuid' => $uuid,
            'name' => $name,
            'avatar' => $avatar,
            'estimated_hours' => $estimatedHours,
            'actual_hours' => $actualMinutes / 60,
        ];

        if ($withPricing) {
            $row['price_per_hour'] = $rate;
            $row['currency'] = $currency;
            $row['total_cost'] = $totalCost ?? ($rate !== null ? round($rate * $actualMinutes / 60, 2) : null);
        }

        return $row;
    }

    private function presentDetail(array $details, ?float $rate, ?string $currency): array
    {
        $tasks = collect($details['tasks'] ?? [])->map(fn ($task) => [
            'uuid' => $task['uuid'],
            'ref' => $task['ref'],
            'title' => $task['title'],
            'status' => $task['status'],
            'project' => ['uuid' => $task['project_uuid'], 'name' => $task['project_name']],
            'estimated_hours' => $task['estimated_hours'] !== null ? (float) $task['estimated_hours'] : null,
            'actual_hours' => ($task['actual_minutes'] ?? 0) / 60,
        ])->values();

        $projects = $tasks->pluck('project')->unique('uuid')->sortBy('name')->values();

        $manual = collect($details['manual'] ?? [])->map(fn ($entry) => [
            'uuid' => $entry['uuid'],
            'description' => $entry['description'],
            'spent_on' => $entry['spent_on'],
            'actual_hours' => ($entry['actual_minutes'] ?? 0) / 60,
        ])->values();

        return [
            'tasks' => $tasks,
            'projects' => $projects,
            'manual' => $manual,
            'pricing' => $rate !== null ? ['price_per_hour' => $rate, 'currency' => $currency] : null,
        ];
    }

    private function availablePeriods(): array
    {
        return TimesheetSnapshot::query()
            ->select('period')
            ->distinct()
            ->orderByDesc('period')
            ->pluck('period')
            ->map(fn ($period) => Carbon::parse($period)->format('Y-m'))
            ->all();
    }

    private function resolveHistoryMonth(Request $request, array $periods): ?string
    {
        if (empty($periods)) {
            return null;
        }

        $requested = (string) $request->query('month');

        return in_array($requested, $periods, true) ? $requested : $periods[0];
    }

    private function periodDate(string $month): string
    {
        return Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
    }
}
