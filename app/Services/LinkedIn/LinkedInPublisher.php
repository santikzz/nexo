<?php

namespace App\Services\LinkedIn;

use App\Models\SocialAccount;
use App\Models\SocialPublication;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

/**
 * Publishes a SocialPublication to a LinkedIn member (or, later, organization)
 * through the Posts API. Unlike meta, linkedin takes the bytes from us: each
 * file is uploaded (images and pdf documents in one go, videos in the parts linkedin asks for),
 * so publishing works without a public media url. The account's external_id is
 * the author urn (urn:li:person:... / urn:li:organization:...).
 */
class LinkedInPublisher
{
    // media processing poll: every 5 s for up to 10 min
    private const POLL_SECONDS = 5;

    private const MAX_POLLS = 120;

    // reserved characters of linkedin's "little text" format
    private const RESERVED = '\\|{}@[]()<>#*_~';

    public function __construct(private LinkedInClient $linkedin) {}

    /** @return array{external_id: string, permalink: ?string} */
    public function publish(SocialPublication $publication, SocialAccount $account): array
    {
        if (! $account->isLinked()) {
            throw new LinkedInApiException('The LinkedIn account is not connected or its access expired. Connect it again.');
        }

        $author = $account->external_id;
        $token = $account->access_token;
        $media = $publication->media ?? [];

        $body = [
            'author' => $author,
            'commentary' => self::commentary($publication->caption ?? ''),
            'visibility' => 'PUBLIC',
            'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];

        if ($media !== [] && $media[0]['type'] === 'document') {
            $body['content'] = ['media' => ['id' => $this->uploadDocument($media[0]['path'], $author, $token), 'title' => $media[0]['title'] ?? 'Document']];
        } elseif ($media !== [] && $media[0]['type'] === 'video') {
            $body['content'] = ['media' => ['id' => $this->uploadVideo($media[0]['path'], $author, $token)]];
        } elseif (count($media) === 1) {
            $body['content'] = ['media' => ['id' => $this->uploadImage($media[0]['path'], $author, $token)]];
        } elseif (count($media) > 1) {
            $images = array_map(fn (array $item) => ['id' => $this->uploadImage($item['path'], $author, $token)], $media);
            $body['content'] = ['multiImage' => ['images' => $images]];
        }

        $response = $this->linkedin->post('posts', $body, $token);
        $id = $response->header('x-restli-id') ?: throw new LinkedInApiException('LinkedIn did not return the post id.');

        return ['external_id' => $id, 'permalink' => "https://www.linkedin.com/feed/update/{$id}/"];
    }

    // escapes the reserved characters and turns #word into a linkedin hashtag
    public static function commentary(string $text): string
    {
        $escape = fn (string $value) => addcslashes($value, self::RESERVED);

        return preg_replace_callback(
            '/#([\p{L}\p{N}_]+)|[\\\\|{}@\[\]()<>#*_~]/u',
            fn (array $match) => isset($match[1]) && $match[1] !== ''
                ? '{hashtag|\\#|'.$escape($match[1]).'}'
                : '\\'.$match[0],
            $text,
        );
    }

    private function uploadImage(string $path, string $owner, string $token): string
    {
        return $this->uploadWhole('images', 'image', $path, $owner, $token);
    }

    // a pdf linkedin shows as a swipeable carousel
    private function uploadDocument(string $path, string $owner, string $token): string
    {
        return $this->uploadWhole('documents', 'document', $path, $owner, $token);
    }

    // images and documents: one upload url for the whole file
    private function uploadWhole(string $kind, string $field, string $path, string $owner, string $token): string
    {
        $init = $this->linkedin->post("{$kind}?action=initializeUpload", [
            'initializeUploadRequest' => ['owner' => $owner],
        ], $token)->json('value');

        $urn = $init[$field] ?? null;
        $url = $init['uploadUrl'] ?? null;
        if (! is_string($urn) || ! is_string($url)) {
            throw new LinkedInApiException("LinkedIn did not return an upload url for the {$field}.");
        }

        $this->linkedin->upload($url, $this->read($path), $token);
        $this->waitFor($kind, $urn, $token);

        return $urn;
    }

    private function uploadVideo(string $path, string $owner, string $token): string
    {
        $disk = Storage::disk(mediaDisk());

        $init = $this->linkedin->post('videos?action=initializeUpload', [
            'initializeUploadRequest' => [
                'owner' => $owner,
                'fileSizeBytes' => $disk->size($path),
                'uploadCaptions' => false,
                'uploadThumbnail' => false,
            ],
        ], $token)->json('value');

        $video = $init['video'] ?? null;
        $parts = $init['uploadInstructions'] ?? null;
        if (! is_string($video) || ! is_array($parts) || $parts === []) {
            throw new LinkedInApiException('LinkedIn did not return the video upload instructions.');
        }

        // the parts come in byte order; read the file once, part by part
        $stream = $disk->readStream($path) ?: throw new LinkedInApiException('The video file could not be read.');
        $etags = [];
        try {
            foreach ($parts as $part) {
                $bytes = $this->readBytes($stream, (int) $part['lastByte'] - (int) $part['firstByte'] + 1);
                $etags[] = $this->linkedin->upload($part['uploadUrl'], $bytes, $token)->header('ETag');
            }
        } finally {
            fclose($stream);
        }

        $this->linkedin->post('videos?action=finalizeUpload', [
            'finalizeUploadRequest' => [
                'video' => $video,
                'uploadToken' => $init['uploadToken'] ?? '',
                'uploadedPartIds' => $etags,
            ],
        ], $token);

        $this->waitFor('videos', $video, $token);

        return $video;
    }

    // images and videos are PROCESSING for a while after the upload
    private function waitFor(string $kind, string $urn, string $token): void
    {
        for ($poll = 0; $poll < self::MAX_POLLS; $poll++) {
            $status = $this->linkedin->get($kind.'/'.rawurlencode($urn), $token)['status'] ?? 'AVAILABLE';

            if ($status === 'AVAILABLE') {
                return;
            }

            if (in_array($status, ['PROCESSING_FAILED', 'FAILED'], true)) {
                throw new LinkedInApiException("LinkedIn could not process the file ({$status}).");
            }

            Sleep::for(self::POLL_SECONDS)->seconds();
        }

        throw new LinkedInApiException('LinkedIn took too long to process the file.');
    }

    private function read(string $path): string
    {
        return Storage::disk(mediaDisk())->get($path) ?? throw new LinkedInApiException('The file could not be read.');
    }

    /** @param resource $stream */
    private function readBytes($stream, int $length): string
    {
        $bytes = '';
        while (strlen($bytes) < $length && ! feof($stream)) {
            $bytes .= fread($stream, $length - strlen($bytes));
        }

        return $bytes;
    }
}
