<?php

namespace App\Services\Meta;

use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\SocialAccountSnapshot;
use Illuminate\Support\Collection;

/**
 * Headline numbers of a project's social accounts: the last 30 full days against
 * the 30 before. Instagram and Facebook name the same idea differently, so each
 * figure adds the matching metric of both.
 */
class ProjectMetricsSummary
{
    public const DAYS = 30;

    private const SUMS = [
        'reach' => ['reach'],
        'views' => ['views', 'page_media_view'],
        'interactions' => ['total_interactions', 'page_post_engagements'],
        'profile_visits' => ['profile_views', 'page_views_total'],
    ];

    /** @return array<string, array{value: int|float|null, previous: int|float|null}>|null null when nothing is stored yet */
    public static function for(Project $project): ?array
    {
        $accountIds = $project->socialAccounts()->pluck('id');

        if ($accountIds->isEmpty()) {
            return null;
        }

        $end = now()->subDay()->startOfDay();
        $start = $end->copy()->subDays(self::DAYS - 1);
        $previousStart = $start->copy()->subDays(self::DAYS);

        $snapshots = SocialAccountSnapshot::whereIn('social_account_id', $accountIds)
            ->whereDate('date', '>=', $previousStart)
            ->whereDate('date', '<=', $end)
            ->get();

        if ($snapshots->isEmpty()) {
            return null;
        }

        [$current, $previous] = $snapshots->partition(fn (SocialAccountSnapshot $snapshot) => $snapshot->date->gte($start));

        $summary = ['followers' => ['value' => self::followers($accountIds), 'previous' => null]];

        foreach (self::SUMS as $key => $metrics) {
            $summary[$key] = [
                'value' => self::sum($current, $metrics),
                'previous' => self::sum($previous, $metrics),
            ];
        }

        return $summary;
    }

    // latest stored follower total of each account, added up
    private static function followers(Collection $accountIds): ?int
    {
        $totals = SocialAccount::whereIn('id', $accountIds)->with('latestSnapshot')->get()
            ->map(fn (SocialAccount $account) => $account->latestSnapshot?->metrics['followers_count'] ?? null)
            ->filter(fn ($value) => $value !== null);

        return $totals->isEmpty() ? null : (int) $totals->sum();
    }

    // null when none of the snapshots carries any of the metrics
    private static function sum(Collection $snapshots, array $metrics): int|float|null
    {
        $values = $snapshots->flatMap(fn (SocialAccountSnapshot $snapshot) => collect($metrics)
            ->map(fn (string $metric) => $snapshot->metrics[$metric] ?? null)
            ->filter(fn ($value) => is_numeric($value)));

        return $values->isEmpty() ? null : $values->sum();
    }
}
