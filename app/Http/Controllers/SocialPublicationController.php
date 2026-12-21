<?php

namespace App\Http\Controllers;

use App\Enums\ProjectPermission;
use App\Mail\NoticeEmail;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\SocialPublication;
use App\Models\SocialPublicationTarget;
use App\Notifications\SocialPublicationNotification;
use App\Services\ImageOptimizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Compose, schedule and approve social publications of a project. Managers
 * (marketing.manage) write them; with requires_approval a marketing.approve
 * holder (the client, by default) approves or rejects before the scheduler
 * publishes. Files are uploaded first (upload) and referenced by path.
 */
class SocialPublicationController extends Controller
{
    private const CAPTION_MAX = 2200;

    private const MEDIA_MAX = 10;

    private const VIDEO_MAX_KB = 204800;

    // linkedin takes documents up to 100 MB
    private const DOCUMENT_MAX_KB = 102400;

    private const TITLE_MAX = 200;

    // images are re-encoded to jpeg inside this box; instagram feed tops out at 1440 wide
    private const IMAGE_BOX = [1440, 1920];

    public function create(Project $project): Response
    {
        $this->authorizeProject($project, ProjectPermission::MarketingManage);

        return Inertia::render('dashboard/projects/marketing/publications/form', [
            'project' => $this->projectProps($project),
            'accounts' => $this->linkedAccounts($project)->map(fn (SocialAccount $account) => $account->present()),
            'publication' => null,
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeProject($project, ProjectPermission::MarketingManage);

        $data = $this->validateData($request, $project);

        $publication = DB::transaction(function () use ($request, $project, $data) {
            $publication = $project->socialPublications()->create([
                ...$this->attributes($data),
                'created_by' => $request->user()->id,
            ]);
            $this->syncTargets($publication, $data['accounts']);

            return $publication;
        });

        $this->notifyApprovers($publication);

        return $this->toList($project)->with('success', $this->savedMessage($publication));
    }

    public function edit(Project $project, SocialPublication $publication): Response
    {
        $this->authorizePublication($project, $publication, ProjectPermission::MarketingManage);
        abort_unless($publication->isEditable(), 403);

        return Inertia::render('dashboard/projects/marketing/publications/form', [
            'project' => $this->projectProps($project),
            'accounts' => $this->linkedAccounts($project)->map(fn (SocialAccount $account) => $account->present()),
            'publication' => $publication->load('targets.account')->present(),
        ]);
    }

    public function update(Request $request, Project $project, SocialPublication $publication): RedirectResponse
    {
        $this->authorizePublication($project, $publication, ProjectPermission::MarketingManage);
        abort_unless($publication->isEditable(), 403);

        $data = $this->validateData($request, $project);
        $previousMedia = $publication->media ?? [];

        DB::transaction(function () use ($publication, $data) {
            // any edit starts over: a new review, and failed targets go again
            $publication->update([
                ...$this->attributes($data),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ]);
            $publication->targets()->delete();
            $this->syncTargets($publication, $data['accounts']);
        });

        $kept = array_column($publication->media, 'path');
        $publication->deleteMediaFiles(array_filter($previousMedia, fn (array $item) => ! in_array($item['path'], $kept, true)));

        $this->notifyApprovers($publication);

        return $this->toList($project)->with('success', $this->savedMessage($publication));
    }

    public function destroy(Project $project, SocialPublication $publication): RedirectResponse
    {
        $this->authorizePublication($project, $publication, ProjectPermission::MarketingManage);
        abort_unless($publication->isEditable(), 403);

        $publication->delete();

        return back()->with('success', 'marketing.publication_deleted');
    }

    public function approve(Request $request, Project $project, SocialPublication $publication): RedirectResponse
    {
        $this->authorizePublication($project, $publication, ProjectPermission::MarketingApprove);
        abort_unless($publication->status === SocialPublication::STATUS_PENDING_APPROVAL, 403);

        $publication->update([
            'status' => SocialPublication::STATUS_SCHEDULED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => null,
        ]);

        $this->notifyCreator($publication, SocialPublicationNotification::APPROVED);

        return back()->with('success', 'marketing.publication_approved');
    }

    public function reject(Request $request, Project $project, SocialPublication $publication): RedirectResponse
    {
        $this->authorizePublication($project, $publication, ProjectPermission::MarketingApprove);
        abort_unless($publication->status === SocialPublication::STATUS_PENDING_APPROVAL, 403);

        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);

        $publication->update([
            'status' => SocialPublication::STATUS_REJECTED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['note'],
        ]);

        $this->notifyCreator($publication, SocialPublicationNotification::REJECTED);

        return back()->with('success', 'marketing.publication_rejected');
    }

    // sends the failed targets again; the ones already published are left alone
    public function retry(Project $project, SocialPublication $publication): RedirectResponse
    {
        $this->authorizePublication($project, $publication, ProjectPermission::MarketingManage);
        abort_unless($publication->status === SocialPublication::STATUS_FAILED, 403);

        DB::transaction(function () use ($publication) {
            $publication->targets()
                ->where('status', SocialPublicationTarget::STATUS_FAILED)
                ->update(['status' => SocialPublicationTarget::STATUS_PENDING, 'error' => null]);
            $publication->update(['status' => SocialPublication::STATUS_SCHEDULED, 'scheduled_at' => null]);
        });

        return back()->with('success', 'marketing.publication_retrying');
    }

    // emails the project's clients (approvers who cannot manage) a message the team wrote,
    // with the link to the publications waiting for them
    public function notifyClients(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeProject($project, ProjectPermission::MarketingManage);

        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        $clients = $project->marketingClients();
        if ($clients->isEmpty()) {
            return back()->with('error', 'marketing.client_none');
        }

        $url = route('projects.marketing.index', ['project' => $project, 'tab' => 'publish']);
        foreach ($clients as $client) {
            Mail::to($client->email)->queue(new NoticeEmail('Contenido para revisar', $project->name, $request->user()->name, $data['message'], $url, 'Ver el contenido para aprobar'));
        }

        return back()->with('success', 'marketing.client_notified');
    }

    // stores one image (as jpeg), video or pdf for the composer; the form references it by path
    public function upload(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($project, ProjectPermission::MarketingManage);

        $request->validate([
            'file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/quicktime,application/pdf', 'max:'.self::VIDEO_MAX_KB],
        ]);

        $file = $request->file('file');
        $dir = SocialPublication::mediaDirFor($project);

        if ($file->getMimeType() === 'application/pdf') {
            $request->validate(['file' => ['max:'.self::DOCUMENT_MAX_KB]]);
            $path = $file->storeAs($dir, Str::random(40).'.pdf', mediaDisk());
            // the file name is the default title linkedin shows on the document
            $title = Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), self::TITLE_MAX, '');

            return response()->json(['path' => $path, 'type' => 'document', 'url' => mediaUrl($path), 'title' => $title]);
        }

        if (str_starts_with((string) $file->getMimeType(), 'video/')) {
            $extension = $file->getMimeType() === 'video/quicktime' ? 'mov' : 'mp4';
            $path = $file->storeAs($dir, Str::random(40).'.'.$extension, mediaDisk());

            return response()->json(['path' => $path, 'type' => 'video', 'url' => mediaUrl($path)]);
        }

        $request->validate(['file' => ImageOptimizer::rules()]);

        $binary = ImageOptimizer::toJpeg($file->getPathname(), 'fit', ...self::IMAGE_BOX);
        if ($binary === null) {
            throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
        }

        $path = $dir.'/'.Str::random(40).'.jpg';
        Storage::disk(mediaDisk())->put($path, $binary);

        return response()->json(['path' => $path, 'type' => 'image', 'url' => mediaUrl($path)]);
    }

    private function validateData(Request $request, Project $project): array
    {
        $dir = preg_quote(SocialPublication::mediaDirFor($project), '/');

        $data = $request->validate([
            'type' => ['required', Rule::in(SocialPublication::TYPES)],
            'accounts' => ['required', 'array', 'min:1'],
            'accounts.*' => ['integer', 'distinct'],
            'media' => ['present', 'array', 'max:'.self::MEDIA_MAX],
            'media.*.path' => ['required', 'string', "regex:/^{$dir}\/[A-Za-z0-9]{40}\.(jpg|mp4|mov|pdf)$/"],
            'media.*.type' => ['required', Rule::in(['image', 'video', 'document'])],
            'media.*.title' => ['nullable', 'string', 'max:'.self::TITLE_MAX],
            'caption' => ['nullable', 'string', 'max:'.self::CAPTION_MAX],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
            'requires_approval' => ['required', 'boolean'],
        ]);

        $accounts = $this->linkedAccounts($project)->whereIn('id', $data['accounts']);
        if ($accounts->count() !== count($data['accounts'])) {
            throw ValidationException::withMessages(['accounts' => 'marketing:publication_bad_account']);
        }

        foreach ($data['media'] as $index => $item) {
            if (! Storage::disk(mediaDisk())->exists($item['path'])) {
                throw ValidationException::withMessages(["media.{$index}.path" => 'marketing:publication_missing_file']);
            }
            // the extension decides the kind; the client cannot relabel a video as an image
            $data['media'][$index]['type'] = match (pathinfo($item['path'], PATHINFO_EXTENSION)) {
                'jpg' => 'image',
                'pdf' => 'document',
                default => 'video',
            };
        }

        $this->validateCombination($data, $accounts->pluck('provider')->unique()->all());

        return $data;
    }

    // what each network accepts for each kind of publication
    private function validateCombination(array $data, array $providers): void
    {
        $media = $data['media'];
        $videos = count(array_filter($media, fn (array $item) => $item['type'] === 'video'));
        $instagram = in_array(SocialAccount::PROVIDER_INSTAGRAM, $providers, true);
        $facebook = in_array(SocialAccount::PROVIDER_FACEBOOK, $providers, true);
        $linkedin = in_array(SocialAccount::PROVIDER_LINKEDIN, $providers, true);
        $movs = count(array_filter($media, fn (array $item) => str_ends_with($item['path'], '.mov')));
        $documents = count(array_filter($media, fn (array $item) => $item['type'] === 'document'));
        $isDocument = $data['type'] === SocialPublication::TYPE_DOCUMENT;

        $error = match (true) {
            $isDocument && ($instagram || $facebook) => 'publication_document_linkedin_only',
            $isDocument && (count($media) !== 1 || $documents !== 1) => 'publication_document_one_pdf',
            $isDocument && blank($media[0]['title'] ?? null) => 'publication_document_title',
            ! $isDocument && $documents > 0 => 'publication_document_one_pdf',
            $media === [] && blank($data['caption'] ?? null) => 'publication_empty',
            $media === [] && $instagram => 'publication_instagram_needs_media',
            $data['type'] === SocialPublication::TYPE_REEL && (count($media) !== 1 || $videos !== 1) => 'publication_reel_one_video',
            $data['type'] === SocialPublication::TYPE_STORY && count($media) !== 1 => 'publication_story_one_file',
            $data['type'] === SocialPublication::TYPE_STORY && ($facebook || $linkedin) => 'publication_story_instagram_only',
            $facebook && count($media) > 1 && $videos > 0 => 'publication_facebook_mixed',
            $linkedin && count($media) > 1 && $videos > 0 => 'publication_linkedin_one_video',
            $linkedin && $movs > 0 => 'publication_linkedin_mp4',
            default => null,
        };

        if ($error) {
            throw ValidationException::withMessages(['media' => "marketing:{$error}"]);
        }
    }

    private function attributes(array $data): array
    {
        return [
            'type' => $data['type'],
            'caption' => $data['type'] === SocialPublication::TYPE_STORY ? null : ($data['caption'] ?? null),
            'media' => array_values(array_map(fn (array $item) => [
                'path' => $item['path'],
                'type' => $item['type'],
                ...($item['type'] === 'document' ? ['title' => trim($item['title'])] : []),
            ], $data['media'])),
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'requires_approval' => $data['requires_approval'],
            'status' => $data['requires_approval'] ? SocialPublication::STATUS_PENDING_APPROVAL : SocialPublication::STATUS_SCHEDULED,
        ];
    }

    private function syncTargets(SocialPublication $publication, array $accountIds): void
    {
        foreach ($accountIds as $accountId) {
            $publication->targets()->create(['social_account_id' => $accountId, 'status' => SocialPublicationTarget::STATUS_PENDING]);
        }
    }

    private function notifyApprovers(SocialPublication $publication): void
    {
        if ($publication->status !== SocialPublication::STATUS_PENDING_APPROVAL) {
            return;
        }

        $recipients = $publication->project->marketingClients()->where('id', '!=', $publication->created_by);

        Notification::send($recipients, new SocialPublicationNotification($publication, SocialPublicationNotification::SUBMITTED));
    }

    private function notifyCreator(SocialPublication $publication, string $event): void
    {
        if ($publication->creator && $publication->creator->id !== request()->user()->id) {
            $publication->creator->notify(new SocialPublicationNotification($publication, $event));
        }
    }

    private function savedMessage(SocialPublication $publication): string
    {
        return match (true) {
            $publication->status === SocialPublication::STATUS_PENDING_APPROVAL => 'marketing.publication_sent_for_approval',
            $publication->scheduled_at !== null => 'marketing.publication_scheduled',
            default => 'marketing.publication_publishing',
        };
    }

    private function linkedAccounts(Project $project)
    {
        return $project->socialAccounts()
            ->whereNotNull('access_token')
            ->orderBy('provider')
            ->orderBy('name')
            ->get()
            ->filter(fn (SocialAccount $account) => $account->isLinked())
            ->values();
    }

    private function projectProps(Project $project): array
    {
        return ['uuid' => $project->uuid, 'name' => $project->name];
    }

    private function toList(Project $project): RedirectResponse
    {
        return redirect()->route('projects.marketing.index', ['project' => $project, 'tab' => 'publish']);
    }

    private function authorizeProject(Project $project, ProjectPermission $permission): void
    {
        abort_unless($project->allows(request()->user(), $permission), 403);
    }

    private function authorizePublication(Project $project, SocialPublication $publication, ProjectPermission $permission): void
    {
        abort_unless($publication->project_id === $project->id, 404);
        $this->authorizeProject($project, $permission);
    }
}
