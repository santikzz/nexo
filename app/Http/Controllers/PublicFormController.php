<?php

namespace App\Http\Controllers;

use App\Models\ClientForm;
use App\Notifications\FormSubmittedNotification;
use App\Support\FormSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The client's side of a form: no account, the token of the link is the only key
 * (so these routes skip csrf, see bootstrap/app.php). Answers save as they are
 * written and can change after sending until the team closes the form.
 */
class PublicFormController extends Controller
{
    private const FILE_MAX_KB = 20480;

    private const FILE_TYPES = 'jpg,jpeg,png,webp,gif,svg,heic,heif,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip,mp4,mov';

    public function show(string $token): Response
    {
        $form = ClientForm::where('token', $token)->firstOrFail();

        return Inertia::render('forms/public', [
            'form' => [
                'token' => $form->token,
                'title' => $form->title,
                'description' => $form->description,
                'success_message' => $form->success_message,
                'is_open' => $form->is_open,
                'submitted' => $form->submitted_at !== null,
                // a closed form shows nothing of what it holds
                'sections' => $form->is_open ? $form->sections : [],
                'answers' => $form->is_open ? $form->presentAnswers() : (object) [],
            ],
        ])->withViewData([
            // whatsapp and mail apps read these for the preview of the link
            'title' => $form->title,
            'robots' => 'noindex',
            'og_title' => $form->title,
            'og_description' => Str::limit(Str::squish($form->description ?? ''), 160),
            'og_image' => asset('logo.png'),
            'og_type' => 'website',
        ]);
    }

    public function save(Request $request, string $token): JsonResponse
    {
        $this->storeAnswers($request, $token);

        return response()->json(['saved' => true]);
    }

    public function submit(Request $request, string $token): JsonResponse
    {
        $form = $this->storeAnswers($request, $token);

        $missing = FormSchema::missing($form->sections, $form->answers);
        $invalid = FormSchema::invalidEmails($form->sections, $form->answers);
        if ($missing !== [] || $invalid !== []) {
            return response()->json(['missing' => $missing, 'invalid' => $invalid], 422);
        }

        $isUpdate = $form->submitted_at !== null;
        $form->update(['submitted_at' => now()]);
        $form->creator?->notify(new FormSubmittedNotification($form, $isUpdate));

        return response()->json(['submitted' => true]);
    }

    public function upload(Request $request, string $token): JsonResponse
    {
        $request->validate([
            'question' => ['required', 'string'],
            'file' => ['required', 'file', 'mimes:'.self::FILE_TYPES, 'max:'.self::FILE_MAX_KB],
        ]);
        $question = $request->input('question');

        $file = $this->locked($token, function (ClientForm $form) use ($request, $question) {
            abort_unless((FormSchema::questions($form->sections)[$question]['type'] ?? null) === 'files', 422);

            $files = $form->answers[$question] ?? [];
            abort_if(count($files) >= ClientForm::FILES_PER_QUESTION, 422);

            $file = $form->storeFile($request->file('file'));
            $form->update([
                'answers' => [...($form->answers ?? []), $question => [...$files, $file]],
                'started_at' => $form->started_at ?? now(),
            ]);

            return $file;
        });

        return response()->json(['id' => $file['id'], 'name' => $file['name'], 'size' => $file['size']]);
    }

    public function deleteFile(string $token, string $file): JsonResponse
    {
        $path = $this->locked($token, function (ClientForm $form) use ($file) {
            $stored = $form->findFile($file) ?? abort(404);

            $answers = $form->answers;
            foreach (FormSchema::questions($form->sections) as $id => $question) {
                if ($question['type'] === 'files' && isset($answers[$id])) {
                    $answers[$id] = array_values(array_filter($answers[$id], fn (array $item) => $item['id'] !== $file));
                }
            }
            $form->update(['answers' => $answers]);

            return $stored['path'];
        });

        Storage::disk(mediaPrivateDisk())->delete($path);

        return response()->json(['deleted' => true]);
    }

    private function storeAnswers(Request $request, string $token): ClientForm
    {
        $data = $request->validate(['answers' => ['present', 'array']]);

        return $this->locked($token, function (ClientForm $form) use ($data) {
            $form->update([
                'answers' => FormSchema::clean($form->sections, $data['answers'], $form->answers ?? []),
                'started_at' => $form->started_at ?? now(),
            ]);

            return $form;
        });
    }

    // all answers share one column: a save and an upload at once must not overwrite each other
    private function locked(string $token, callable $change): mixed
    {
        return DB::transaction(function () use ($token, $change) {
            $form = ClientForm::where('token', $token)->lockForUpdate()->firstOrFail();
            abort_unless($form->is_open, 403);

            return $change($form);
        });
    }
}
