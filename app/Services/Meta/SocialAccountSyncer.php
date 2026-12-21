<?php

namespace App\Services\Meta;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Stores daily account metrics and instagram posts of a social account, both for
 * the daily sync (yesterday + recent posts) and the history backfill (older days +
 * every post). Metric names follow the Graph API; meta deprecates them often, so a
 * rejected metric is skipped instead of failing the whole sync. Facebook posts
 * need pages_read_user_content, which the login config does not ask for yet.
 */
class SocialAccountSyncer
{
    // meta keeps insights for two years; one day less so `since` is always accepted
    public const HISTORY_DAYS = 729;

    // instagram follower_count (new followers per day) only covers the last 30 days
    private const NEW_FOLLOWERS_DAYS = 30;

    private const INSTAGRAM_METRICS = [
        'reach', 'views', 'accounts_engaged', 'total_interactions', 'likes', 'comments',
        'shares', 'saves', 'replies', 'profile_views', 'profile_links_taps', 'website_clicks',
    ];

    private const INSTAGRAM_POST_METRICS = ['reach', 'views', 'saved', 'shares', 'total_interactions', 'likes', 'comments'];

    // extra post metrics meta only serves for some media types (times in ms, skip rate in %)
    private const INSTAGRAM_POST_EXTRA_METRICS = [
        'reel' => ['ig_reels_avg_watch_time', 'ig_reels_video_view_total_time', 'reels_skip_rate'],
        'feed' => ['follows', 'profile_visits'],
    ];

    private const FACEBOOK_METRICS = [
        'page_media_view', 'page_total_media_view_unique', 'page_post_engagements',
        'page_views_total', 'page_daily_follows_unique', 'page_video_views', 'page_follows',
    ];

    // posts published within this window get their insights refreshed by the daily sync
    private const POST_REFRESH_DAYS = 30;

    private const POSTS_PER_PAGE = 25;

    public function __construct(private MetaClient $meta) {}

    // daily run: $day is the day the insights cover; follower counts are taken now
    public function sync(SocialAccount $account, Carbon $day): void
    {
        $day = $day->copy()->startOfDay();

        if ($account->provider === SocialAccount::PROVIDER_INSTAGRAM) {
            $profile = $this->meta->read($account->external_id, ['fields' => 'followers_count,follows_count,media_count'], $account->access_token);

            $this->storeSnapshot($account, $day, [
                'followers_count' => $profile['followers_count'] ?? null,
                'follows_count' => $profile['follows_count'] ?? null,
                'media_count' => $profile['media_count'] ?? null,
                ...$this->instagramDay($account, $day),
                ...($this->instagramNewFollowers($account, $day, $day)[$day->toDateString()] ?? []),
            ]);

            $this->syncInstagramPosts($account);

            return;
        }

        $profile = $this->meta->read($account->external_id, ['fields' => 'followers_count,fan_count'], $account->access_token);

        $this->storeSnapshot($account, $day, [
            'followers_count' => $profile['followers_count'] ?? null,
            'fan_count' => $profile['fan_count'] ?? null,
            ...($this->facebookSeries($account, $day, $day)[$day->toDateString()] ?? []),
        ]);
    }

    /**
     * History backfill of the days between $from and $to (inclusive, at most 30).
     * Values already stored win: the daily sync knows more (follower totals).
     */
    public function backfillMetrics(SocialAccount $account, Carbon $from, Carbon $to): void
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();

        if ($account->provider === SocialAccount::PROVIDER_FACEBOOK) {
            foreach ($this->facebookSeries($account, $from, $to) as $date => $metrics) {
                // page_follows is the follower total of that day
                $this->storeSnapshot($account, Carbon::parse($date), [...$metrics, 'followers_count' => $metrics['page_follows'] ?? null], keepExisting: true);
            }

            return;
        }

        $newFollowers = $this->instagramNewFollowers($account, $from, $to);

        for ($day = $to->copy(); $day->gte($from); $day->subDay()) {
            $this->storeSnapshot($account, $day->copy(), [
                ...$this->instagramDay($account, $day),
                ...($newFollowers[$day->toDateString()] ?? []),
            ], keepExisting: true);
        }
    }

    /**
     * Stores one page of instagram posts and returns the cursor of the next page
     * (null when done). The daily run reads only the first page and refreshes posts
     * younger than POST_REFRESH_DAYS; the backfill walks every page and refreshes all.
     */
    public function syncInstagramPosts(SocialAccount $account, ?string $after = null, bool $refreshAll = false): ?string
    {
        $media = $this->meta->read("{$account->external_id}/media", array_filter([
            'fields' => 'id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count',
            'limit' => self::POSTS_PER_PAGE,
            'after' => $after,
        ]), $account->access_token);

        foreach ($media['data'] ?? [] as $item) {
            if (! empty($item['id'])) {
                $this->storePost($account, $item, $refreshAll);
            }
        }

        return isset($media['paging']['next']) ? ($media['paging']['cursors']['after'] ?? null) : null;
    }

    private function storePost(SocialAccount $account, array $item, bool $refresh): void
    {
        $post = SocialPost::firstOrNew(['social_account_id' => $account->id, 'external_id' => (string) $item['id']]);
        $publishedAt = isset($item['timestamp']) ? Carbon::parse($item['timestamp']) : null;

        $post->fill([
            'type' => $this->postType($item),
            'caption' => $item['caption'] ?? null,
            'permalink' => $item['permalink'] ?? null,
            'published_at' => $publishedAt,
        ]);

        $fresh = $publishedAt === null || $publishedAt->gt(now()->subDays(self::POST_REFRESH_DAYS));
        if ($refresh || $fresh || $post->metrics === null) {
            $post->metrics = [
                'likes' => $item['like_count'] ?? null,
                'comments' => $item['comments_count'] ?? null,
                ...$this->postInsights((string) $item['id'], $post->type, $account),
            ];
            $post->metrics_updated_at = now();
        }

        $post->save();
    }

    private function storeSnapshot(SocialAccount $account, Carbon $day, array $metrics, bool $keepExisting = false): void
    {
        $metrics = array_filter($metrics, fn ($value) => $value !== null);

        // whereDate: the date column holds a time part on some drivers
        $snapshot = $account->snapshots()->whereDate('date', $day)->first() ?? $account->snapshots()->make(['date' => $day]);
        $existing = $snapshot->metrics ?? [];

        $snapshot->metrics = $keepExisting ? [...$metrics, ...$existing] : [...$existing, ...$metrics];
        $snapshot->save();
    }

    // instagram day totals: these metrics only come as total_value, one day per call
    private function instagramDay(SocialAccount $account, Carbon $day): array
    {
        $rows = $this->insights($account, self::INSTAGRAM_METRICS, [
            'period' => 'day',
            'metric_type' => 'total_value',
            'since' => $day->copy()->startOfDay()->timestamp,
            'until' => $day->copy()->addDay()->startOfDay()->timestamp,
        ]);

        $values = [];
        foreach ($rows as $row) {
            $values[$row['name']] = $row['total_value']['value'] ?? null;
        }

        return $values;
    }

    /** @return array<string, array{new_followers: int}> keyed by date */
    private function instagramNewFollowers(SocialAccount $account, Carbon $from, Carbon $to): array
    {
        $oldest = now()->subDays(self::NEW_FOLLOWERS_DAYS)->startOfDay();
        $from = $from->copy()->max($oldest);

        if ($from->gt($to) || $to->gte(now()->startOfDay())) {
            return [];
        }

        $series = $this->series($account, ['follower_count'], $from, $to);

        return array_map(fn ($metrics) => ['new_followers' => $metrics['follower_count'] ?? null], $series);
    }

    /** @return array<string, array<string, int|float|null>> keyed by date */
    private function facebookSeries(SocialAccount $account, Carbon $from, Carbon $to): array
    {
        return $this->series($account, self::FACEBOOK_METRICS, $from, $to);
    }

    /**
     * Time-series insights between two days, keyed by the day each value covers.
     * Meta closes a day at midnight pacific time, so end_time is the next day.
     *
     * @return array<string, array<string, int|float|null>>
     */
    private function series(SocialAccount $account, array $metrics, Carbon $from, Carbon $to): array
    {
        $rows = $this->insights($account, $metrics, [
            'period' => 'day',
            'since' => $from->copy()->startOfDay()->timestamp,
            'until' => $to->copy()->addDay()->startOfDay()->timestamp,
        ]);

        $series = [];
        foreach ($rows as $row) {
            foreach ($row['values'] ?? [] as $point) {
                if (! isset($point['end_time'])) {
                    continue;
                }

                $date = Carbon::parse($point['end_time'])->subDay()->toDateString();
                $series[$date][$row['name']] = $point['value'] ?? null;
            }
        }

        return $series;
    }

    /**
     * Asks for every metric at once; if meta rejects the set (one deprecated
     * metric fails the whole call) it falls back to one call per metric.
     * Token and rate-limit errors always bubble up.
     *
     * @param  list<string>  $metrics
     * @return list<array<string, mixed>> raw insight rows
     */
    private function insights(SocialAccount $account, array $metrics, array $query): array
    {
        try {
            return $this->readInsights($account, $metrics, $query);
        } catch (MetaApiException $e) {
            if ($e->fatal()) {
                throw $e;
            }
        }

        $rows = [];
        foreach ($metrics as $metric) {
            try {
                $rows = [...$rows, ...$this->readInsights($account, [$metric], $query)];
            } catch (MetaApiException $e) {
                if ($e->fatal()) {
                    throw $e;
                }

                Log::info("Meta metric {$metric} skipped for social account {$account->id}: {$e->getMessage()}");
            }
        }

        return $rows;
    }

    private function readInsights(SocialAccount $account, array $metrics, array $query): array
    {
        $response = $this->meta->read("{$account->external_id}/insights", [
            ...$query,
            'metric' => implode(',', $metrics),
        ], $account->access_token);

        return array_values(array_filter($response['data'] ?? [], fn ($row) => is_array($row) && ! empty($row['name'])));
    }

    private function postType(array $item): string
    {
        if (strtolower($item['media_product_type'] ?? '') === 'reels') {
            return 'reel';
        }

        return strtolower($item['media_type'] ?? 'post');
    }

    /**
     * Insights of one post: the common metrics plus the ones of its type. When meta
     * rejects the type extras the common set is asked alone; when that fails too
     * only the like/comment counts stay.
     */
    private function postInsights(string $mediaId, string $type, SocialAccount $account): array
    {
        $extra = self::INSTAGRAM_POST_EXTRA_METRICS[$type === 'reel' ? 'reel' : 'feed'];

        foreach ([[...self::INSTAGRAM_POST_METRICS, ...$extra], self::INSTAGRAM_POST_METRICS] as $metrics) {
            try {
                $response = $this->meta->read("{$mediaId}/insights", ['metric' => implode(',', $metrics)], $account->access_token);

                return $this->postValues($response);
            } catch (MetaApiException $e) {
                if ($e->fatal()) {
                    throw $e;
                }

                Log::info("Meta post insights rejected for media {$mediaId}: {$e->getMessage()}");
            }
        }

        return [];
    }

    private function postValues(array $response): array
    {
        return collect($response['data'] ?? [])
            ->filter(fn ($row) => ! empty($row['name']))
            ->mapWithKeys(fn ($row) => [$row['name'] => $row['values'][0]['value'] ?? $row['total_value']['value'] ?? null])
            ->all();
    }
}
