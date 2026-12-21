<?php

namespace App\Services\Meta;

use App\Models\SocialAccount;
use App\Models\SocialPublication;
use Illuminate\Support\Sleep;

/**
 * Publishes a SocialPublication to one account through the Graph API. Meta
 * downloads every file from its public media url, so the media disk must be
 * reachable from the internet. Instagram builds a container per file, waits for
 * video processing, then publishes; facebook posts photos, videos or text.
 * The composer validation already ruled out combinations meta does not take.
 */
class MetaPublisher
{
    // video processing poll: every 5 s for up to 10 min
    private const POLL_SECONDS = 5;

    private const MAX_POLLS = 120;

    public function __construct(private MetaClient $meta) {}

    /** @return array{external_id: string, permalink: ?string} */
    public function publish(SocialPublication $publication, SocialAccount $account): array
    {
        if (! $account->isLinked()) {
            throw new MetaApiException('The account has no access to Meta. Connect Meta again.');
        }

        return $account->provider === SocialAccount::PROVIDER_INSTAGRAM
            ? $this->instagram($publication, $account)
            : $this->facebook($publication, $account);
    }

    private function instagram(SocialPublication $publication, SocialAccount $account): array
    {
        $media = $this->media($publication);
        $caption = $publication->caption ?? '';

        $container = match (true) {
            $publication->type === SocialPublication::TYPE_STORY => $this->container($account, [
                'media_type' => 'STORIES',
                ...$this->source($media[0]),
            ]),
            count($media) > 1 => $this->carousel($account, $media, $caption),
            $media[0]['type'] === 'video' => $this->container($account, [
                'media_type' => 'REELS',
                'video_url' => $media[0]['url'],
                'caption' => $caption,
                'share_to_feed' => 'true',
            ]),
            default => $this->container($account, ['image_url' => $media[0]['url'], 'caption' => $caption]),
        };

        $this->waitFor($container, $account);

        $published = $this->meta->write("{$account->external_id}/media_publish", ['creation_id' => $container], $account->access_token);
        $id = (string) ($published['id'] ?? throw new MetaApiException('Meta did not return the published media id.'));

        return ['external_id' => $id, 'permalink' => $this->permalink($id, 'permalink', $account)];
    }

    private function carousel(SocialAccount $account, array $media, string $caption): string
    {
        $children = [];
        foreach ($media as $item) {
            $child = $this->container($account, [
                'is_carousel_item' => 'true',
                ...($item['type'] === 'video' ? ['media_type' => 'VIDEO'] : []),
                ...$this->source($item),
            ]);
            $this->waitFor($child, $account);
            $children[] = $child;
        }

        return $this->container($account, [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'caption' => $caption,
        ]);
    }

    private function container(SocialAccount $account, array $params): string
    {
        $response = $this->meta->write("{$account->external_id}/media", $params, $account->access_token);

        return (string) ($response['id'] ?? throw new MetaApiException('Meta did not return a media container.'));
    }

    // containers with video stay IN_PROGRESS while meta processes them
    private function waitFor(string $container, SocialAccount $account): void
    {
        for ($poll = 0; $poll < self::MAX_POLLS; $poll++) {
            $status = $this->meta->read($container, ['fields' => 'status_code,status'], $account->access_token);
            $code = $status['status_code'] ?? 'FINISHED';

            if ($code === 'FINISHED' || $code === 'PUBLISHED') {
                return;
            }

            if ($code === 'ERROR' || $code === 'EXPIRED') {
                throw new MetaApiException('Meta could not process the media: '.($status['status'] ?? $code));
            }

            Sleep::for(self::POLL_SECONDS)->seconds();
        }

        throw new MetaApiException('Meta took too long to process the video.');
    }

    private function facebook(SocialPublication $publication, SocialAccount $account): array
    {
        $media = $this->media($publication);
        $page = $account->external_id;
        $caption = $publication->caption ?? '';

        if ($media === []) {
            $post = $this->meta->write("{$page}/feed", ['message' => $caption], $account->access_token);
        } elseif ($media[0]['type'] === 'video') {
            $post = $this->meta->write("{$page}/videos", ['file_url' => $media[0]['url'], 'description' => $caption], $account->access_token);
        } elseif (count($media) === 1) {
            $post = $this->meta->write("{$page}/photos", ['url' => $media[0]['url'], 'message' => $caption], $account->access_token);
        } else {
            // several photos: upload them unpublished, then attach them to one post
            $attached = [];
            foreach ($media as $index => $item) {
                $photo = $this->meta->write("{$page}/photos", ['url' => $item['url'], 'published' => 'false'], $account->access_token);
                $attached["attached_media[{$index}]"] = json_encode(['media_fbid' => $photo['id'] ?? null]);
            }
            $post = $this->meta->write("{$page}/feed", ['message' => $caption, ...$attached], $account->access_token);
        }

        $id = (string) ($post['post_id'] ?? $post['id'] ?? throw new MetaApiException('Meta did not return the post id.'));

        return ['external_id' => $id, 'permalink' => $this->permalink($id, 'permalink_url', $account)];
    }

    /** @return list<array{type: string, url: string}> */
    private function media(SocialPublication $publication): array
    {
        return array_map(
            fn (array $item) => ['type' => $item['type'], 'url' => mediaUrl($item['path'])],
            $publication->media ?? [],
        );
    }

    private function source(array $item): array
    {
        return $item['type'] === 'video' ? ['video_url' => $item['url']] : ['image_url' => $item['url']];
    }

    // the link is a nicety: a failure here must not mark a published post as failed
    private function permalink(string $id, string $field, SocialAccount $account): ?string
    {
        try {
            return $this->meta->read($id, ['fields' => $field], $account->access_token)[$field] ?? null;
        } catch (MetaApiException) {
            return null;
        }
    }
}
