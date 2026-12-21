<?php

use App\Mail\NoticeEmail;
use App\Models\ClientForm;
use App\Models\FormTemplate;
use App\Models\Project;
use App\Models\User;
use App\Notifications\FormSubmittedNotification;
use Database\Seeders\FormTemplateSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake(mediaPrivateDisk());
    Notification::fake();
    Mail::fake();

    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->member = User::factory()->create();
    $this->member->assignRole('member');
    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');

    $this->project = Project::factory()->create();
    $this->otherProject = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->guest->id]);

    $this->template = FormTemplate::create(templateData());
});

function formSections(): array
{
    $question = fn (string $id, string $type, bool $required = false, array $extra = []) => [
        'id' => $id, 'type' => $type, 'label' => "Question {$id}", 'help' => null, 'required' => $required, ...$extra,
    ];

    return [
        ['title' => 'You', 'description' => null, 'questions' => [
            $question('name', 'short', true),
            $question('mail', 'email', true),
        ]],
        ['title' => 'Style', 'description' => null, 'questions' => [
            $question('look', 'multiple', false, ['options' => ['A', 'B', 'C'], 'allow_other' => true, 'max' => 2]),
            $question('mood', 'grid', false, ['rows' => [['left' => 'Calm', 'right' => 'Loud'], ['left' => 'Old', 'right' => 'New']]]),
            $question('logo', 'files'),
        ]],
    ];
}

function templateData(array $changes = []): array
{
    return ['name' => 'Landing', 'title' => 'Your website', 'description' => 'Hi', 'success_message' => 'Thanks', 'sections' => formSections(), ...$changes];
}

function sentForm(array $changes = []): ClientForm
{
    return ClientForm::create([...templateData(), 'client_name' => 'Acme', 'created_by' => test()->member->id, 'is_open' => true, ...$changes])->refresh();
}

function validAnswers(): array
{
    return ['name' => 'Ana', 'mail' => 'ana@example.com'];
}

test('unauthenticated users are redirected to login', function () {
    $form = sentForm();

    $this->get('/dashboard/forms')->assertRedirect('/login');
    $this->get("/dashboard/forms/{$form->uuid}")->assertRedirect('/login');
    $this->post('/dashboard/forms/templates', templateData())->assertRedirect('/login');
});

test('clients cannot open the team side', function () {
    $form = sentForm(['project_id' => $this->project->id]);
    $this->actingAs($this->guest);

    $this->get('/dashboard/forms')->assertForbidden();
    $this->get("/dashboard/projects/{$this->project->uuid}/forms")->assertForbidden();
    $this->get("/dashboard/forms/{$form->uuid}")->assertForbidden();
    $this->get('/dashboard/forms/templates/create')->assertForbidden();
    $this->delete("/dashboard/forms/{$form->uuid}")->assertForbidden();
});

test('members only see forms of their projects and the ones without a project', function () {
    sentForm(['client_name' => 'Free']);
    sentForm(['client_name' => 'Mine', 'project_id' => $this->project->id]);
    $hidden = sentForm(['client_name' => 'Hidden', 'project_id' => $this->otherProject->id]);

    $this->actingAs($this->member)->get('/dashboard/forms?sort=client_name&direction=asc')->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard/forms/index')
            ->has('forms.data', 2)
            ->where('forms.data.0.client_name', 'Free')
            ->where('forms.data.1.client_name', 'Mine')
            ->has('projects', 1));
    $this->get("/dashboard/forms/{$hidden->uuid}")->assertForbidden();
    $this->put("/dashboard/forms/{$hidden->uuid}", ['client_name' => 'x', 'is_open' => true])->assertForbidden();
    $this->delete("/dashboard/forms/{$hidden->uuid}")->assertForbidden();
    $this->post("/dashboard/forms/{$hidden->uuid}/send", ['email' => 'a@b.com', 'message' => 'x'])->assertForbidden();
    $this->get("/dashboard/projects/{$this->otherProject->uuid}/forms")->assertForbidden();

    $this->actingAs($this->admin)->get('/dashboard/forms')->assertInertia(fn ($page) => $page->has('forms.data', 3));
});

test('the project tab lists only its forms', function () {
    sentForm();
    sentForm(['client_name' => 'Mine', 'project_id' => $this->project->id]);

    $this->actingAs($this->member)->get("/dashboard/projects/{$this->project->uuid}/forms")->assertOk()
        ->assertInertia(fn ($page) => $page->has('forms.data', 1)->where('project.uuid', $this->project->uuid));
});

test('the list filters by status', function () {
    sentForm();
    sentForm(['started_at' => now()]);
    sentForm(['client_name' => 'Done', 'started_at' => now(), 'submitted_at' => now()]);

    $this->actingAs($this->member)->get('/dashboard/forms?status=submitted')
        ->assertInertia(fn ($page) => $page->has('forms.data', 1)->where('forms.data.0.client_name', 'Done'));
});

test('members manage templates', function () {
    $this->actingAs($this->member);

    $this->post('/dashboard/forms/templates', templateData(['name' => 'SaaS']))->assertRedirect('/dashboard/forms?tab=templates');
    $template = FormTemplate::firstWhere('name', 'SaaS');
    expect($template->created_by)->toBe($this->member->id)->and($template->sections)->toEqual(formSections());

    $this->get("/dashboard/forms/templates/{$template->uuid}/edit")->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard/forms/template')->where('template.name', 'SaaS'));
    $this->put("/dashboard/forms/templates/{$template->uuid}", templateData(['name' => 'App']))->assertSessionHasNoErrors();
    expect($template->refresh()->name)->toBe('App');

    $this->post("/dashboard/forms/templates/{$template->uuid}/duplicate")->assertRedirect();
    expect(FormTemplate::firstWhere('name', 'App (copia)')->uuid)->not->toBe($template->uuid);

    $this->delete("/dashboard/forms/templates/{$template->uuid}")->assertRedirect();
    expect(FormTemplate::find($template->id))->toBeNull();
});

test('templates are validated', function (array $changes, string $error) {
    $this->actingAs($this->member)->post('/dashboard/forms/templates', templateData($changes))->assertSessionHasErrors($error);
})->with([
    'no name' => [['name' => ''], 'name'],
    'no sections' => [['sections' => []], 'sections'],
    'empty section' => [['sections' => [['title' => 'x', 'questions' => []]]], 'sections.0.questions'],
    'unknown type' => [['sections' => [['questions' => [['id' => 'a', 'type' => 'nope', 'label' => 'x', 'required' => false]]]]], 'sections.0.questions.0.type'],
    'choice without options' => [['sections' => [['questions' => [['id' => 'a', 'type' => 'single', 'label' => 'x', 'required' => false]]]]], 'sections.0.questions.0.options'],
]);

test('sending copies the template, so later edits do not reach the client', function () {
    $response = $this->actingAs($this->member)->post('/dashboard/forms', [
        'template' => $this->template->uuid, 'client_name' => 'Acme', 'project' => $this->project->uuid,
    ]);

    $form = ClientForm::sole();
    $response->assertRedirect("/dashboard/forms/{$form->uuid}?share=1");
    expect($form->project_id)->toBe($this->project->id)->and(strlen($form->token))->toBe(40);

    $this->template->update(['title' => 'Changed']);
    $this->template->delete();
    expect($form->refresh()->title)->toBe('Your website');
});

test('a form cannot be put in a project of others', function () {
    $this->actingAs($this->member)->post('/dashboard/forms', [
        'template' => $this->template->uuid, 'client_name' => 'Acme', 'project' => $this->otherProject->uuid,
    ])->assertSessionHasErrors('project');

    expect(ClientForm::count())->toBe(0);
});

test('the link is emailed to the client', function () {
    $form = sentForm();
    $url = "/dashboard/forms/{$form->uuid}/send";

    $this->actingAs($this->member)->post($url, ['email' => 'client@example.com', 'message' => 'Hi'])->assertSessionHas('success');
    Mail::assertQueued(NoticeEmail::class, fn (NoticeEmail $mail) => $mail->hasTo('client@example.com') && str_contains($mail->render(), $form->publicUrl()));

    $this->post($url, ['email' => 'nope', 'message' => ''])->assertSessionHasErrors(['email', 'message']);
});

test('the client opens the link without an account', function () {
    $form = sentForm();

    $this->get("/f/{$form->token}")->assertOk()
        ->assertInertia(fn ($page) => $page->component('forms/public')
            ->where('form.title', 'Your website')
            ->has('form.sections', 2)
            ->missing('form.client_name'));
    // the preview of the link in whatsapp
    $this->get("/f/{$form->token}")->assertSee('<meta property="og:title" content="Your website">', false);
    $this->get('/f/wrong')->assertNotFound();
    $this->get("/f/{$form->uuid}")->assertNotFound();
});

test('answers are saved as a draft and wrong values are dropped', function () {
    $form = sentForm();

    $this->putJson("/f/{$form->token}", ['answers' => [
        'name' => 'Ana',
        'look' => ['choices' => ['A', 'hack', 'B', 'C'], 'other' => 'x'],
        'mood' => [0 => 4, 1 => 9],
        'logo' => [['id' => 'x', 'path' => '../secret']],
        'unknown' => 'x',
    ]])->assertOk();

    expect($form->refresh()->answers)->toEqual([
        'name' => 'Ana',
        'look' => ['choices' => ['A', 'B'], 'other' => null],
        'mood' => [0 => 4],
    ])->and($form->status())->toBe('started');
    Notification::assertNothingSent();
});

test('a form is sent only with its required answers', function () {
    $form = sentForm();

    $this->postJson("/f/{$form->token}/submit", ['answers' => ['mail' => 'nope']])
        ->assertStatus(422)->assertExactJson(['missing' => ['name'], 'invalid' => ['mail']]);
    expect($form->refresh()->status())->toBe('started')->and($form->answers)->toBe(['mail' => 'nope']);
    Notification::assertNothingSent();
});

test('sending notifies who created the form, and says when answers change', function () {
    $form = sentForm();

    $this->postJson("/f/{$form->token}/submit", ['answers' => validAnswers()])->assertOk();
    expect($form->refresh()->status())->toBe('submitted');
    $this->postJson("/f/{$form->token}/submit", ['answers' => validAnswers()])->assertOk();

    $updates = Notification::sent($this->member, FormSubmittedNotification::class)
        ->map(fn ($notification) => $notification->toArray($this->member)['is_update'] ?? $notification->toArray($this->member)['data']['is_update'] ?? null);
    expect($updates->all())->toBe([false, true]);
});

test('a closed form shows and takes nothing', function () {
    $form = sentForm(['answers' => ['name' => 'Ana']]);
    $this->actingAs($this->member)->put("/dashboard/forms/{$form->uuid}", ['client_name' => 'Acme', 'is_open' => false])->assertSessionHasNoErrors();

    $this->get("/f/{$form->token}")->assertOk()->assertInertia(fn ($page) => $page->where('form.is_open', false)->where('form.sections', []));
    $this->putJson("/f/{$form->token}", ['answers' => ['name' => 'x']])->assertForbidden();
    $this->postJson("/f/{$form->token}/submit", ['answers' => validAnswers()])->assertForbidden();
    expect($form->refresh()->answers)->toBe(['name' => 'Ana']);
});

test('the client uploads files, the team downloads them', function () {
    $form = sentForm();
    $disk = Storage::disk(mediaPrivateDisk());

    $file = $this->post("/f/{$form->token}/files", ['question' => 'logo', 'file' => UploadedFile::fake()->image('logo.png')])
        ->assertOk()->assertJsonMissing(['path'])->json();
    $path = $form->refresh()->answers['logo'][0]['path'];
    $disk->assertExists($path);

    // saving text keeps the files
    $this->putJson("/f/{$form->token}", ['answers' => ['name' => 'Ana']])->assertOk();
    expect($form->refresh()->answers['logo'])->toHaveCount(1);

    $this->get("/dashboard/forms/{$form->uuid}/files/{$file['id']}")->assertRedirect('/login');
    $this->actingAs($this->member)->get("/dashboard/forms/{$form->uuid}/files/{$file['id']}")->assertRedirect();
    $this->get("/dashboard/forms/{$form->uuid}/files/nope")->assertNotFound();

    $this->deleteJson("/f/{$form->token}/files/{$file['id']}")->assertOk();
    $disk->assertMissing($path);
});

test('uploads are limited by type, question and count', function () {
    $form = sentForm();
    $upload = fn (string $question, UploadedFile $file) => $this->postJson("/f/{$form->token}/files", ['question' => $question, 'file' => $file]);

    $upload('logo', UploadedFile::fake()->create('run.exe', 10))->assertStatus(422);
    $upload('logo', UploadedFile::fake()->create('big.pdf', 20481, 'application/pdf'))->assertStatus(422);
    $upload('name', UploadedFile::fake()->image('a.png'))->assertStatus(422);

    $file = ['id' => 'x', 'name' => 'x', 'size' => 1, 'path' => 'x'];
    $form->update(['answers' => ['logo' => array_fill(0, ClientForm::FILES_PER_QUESTION, $file)]]);
    $upload('logo', UploadedFile::fake()->image('a.png'))->assertStatus(422);
});

test('deleting a form or its project removes the files', function () {
    $disk = Storage::disk(mediaPrivateDisk());
    $single = sentForm();
    $inProject = sentForm(['project_id' => $this->project->id]);
    $disk->put($single->mediaDir().'/a.png', 'x');
    $disk->put($inProject->mediaDir().'/a.png', 'x');

    $this->actingAs($this->member)->delete("/dashboard/forms/{$single->uuid}")->assertRedirect('/dashboard/forms');
    $disk->assertMissing($single->mediaDir().'/a.png');

    $this->project->delete();
    expect(ClientForm::count())->toBe(0);
    $disk->assertMissing($inProject->mediaDir().'/a.png');
});

test('the seeded landing template is valid and keeps the changes of the team', function () {
    $this->seed(FormTemplateSeeder::class);
    $template = FormTemplate::firstWhere('name', 'Primer cliente: página web');

    expect($template->summary())->toMatchArray(['sections_count' => 8, 'questions_count' => 51]);
    $this->actingAs($this->member)->put("/dashboard/forms/templates/{$template->uuid}", [...$template->present(), 'title' => 'Ours'])->assertSessionHasNoErrors();

    $this->seed(FormTemplateSeeder::class);
    expect($template->refresh()->title)->toBe('Ours');
});
