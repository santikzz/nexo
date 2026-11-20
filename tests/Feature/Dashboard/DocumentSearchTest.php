<?php

use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use App\Support\BlockNoteText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake(mediaPrivateDisk());

    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id]);
});

// a representative blocknote document: paragraph with a styled span and a link,
// a nested child block, and a table in both known cell shapes.
function blockNoteFixture(): array
{
    return [
        [
            'type' => 'paragraph',
            'content' => [
                ['type' => 'text', 'text' => 'alpha paragraph', 'styles' => []],
                ['type' => 'link', 'href' => 'https://example.com', 'content' => [
                    ['type' => 'text', 'text' => 'bravo link', 'styles' => []],
                ]],
            ],
            'children' => [
                [
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => 'charlie child', 'styles' => []]],
                ],
            ],
        ],
        [
            'type' => 'image',
            'props' => ['name' => 'delta.png', 'caption' => 'echo caption'],
        ],
        [
            'type' => 'table',
            'content' => [
                'type' => 'tableContent',
                'rows' => [
                    // legacy shape: cell is the inline content array itself
                    ['cells' => [[['type' => 'text', 'text' => 'foxtrot legacy cell', 'styles' => []]]]],
                    // current shape: tableCell object wrapping the inline content
                    ['cells' => [['type' => 'tableCell', 'content' => [['type' => 'text', 'text' => 'golf object cell', 'styles' => []]]]]],
                ],
            ],
        ],
    ];
}

// ---------------------------------------------------------------------------
// extraction
// ---------------------------------------------------------------------------

test('the blocknote extractor walks paragraphs, links, children, captions and both table cell shapes', function () {
    $text = BlockNoteText::extract(blockNoteFixture());

    foreach (['alpha paragraph', 'bravo link', 'charlie child', 'delta.png', 'echo caption', 'foxtrot legacy cell', 'golf object cell'] as $expected) {
        expect($text)->toContain($expected);
    }
});

test('the extractor survives malformed content', function () {
    expect(BlockNoteText::extract([['content' => 'not-an-array'], ['children' => [null]], 'junk']))->toBeString();
});

test('saving rich content keeps search_text in sync', function () {
    $document = Document::factory()->personal()->create(['created_by' => $this->member->id, 'content' => blockNoteFixture()]);

    expect($document->refresh()->search_text)->toContain('alpha paragraph');

    $document->content = [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'rewritten body', 'styles' => []]]]];
    $document->save();

    expect($document->refresh()->search_text)->toContain('rewritten body')
        ->not->toContain('alpha paragraph');
});

test('a file document gets its file name as search text immediately', function () {
    $document = Document::factory()->file()->personal()->create(['created_by' => $this->member->id]);

    expect($document->refresh()->search_text)->toBe('report.pdf');
});

test('uploading a text file extracts its contents into search_text', function () {
    $this->actingAs($this->member)->post('/dashboard/documents', [
        'type' => 'file',
        'title' => 'notes.txt',
        'file' => UploadedFile::fake()->createWithContent('notes.txt', 'kilo searchable body'),
    ])->assertRedirect();

    $document = Document::where('title', 'notes.txt')->first();
    expect($document->search_text)->toContain('kilo searchable body');
});

test('an unreadable file falls back to the file name', function () {
    $this->actingAs($this->member)->post('/dashboard/documents', [
        'type' => 'file',
        'title' => 'broken.pdf',
        'file' => UploadedFile::fake()->createWithContent('broken.pdf', 'not a real pdf'),
    ])->assertRedirect();

    expect(Document::where('title', 'broken.pdf')->first()->search_text)->toBe('broken.pdf');
});

// ---------------------------------------------------------------------------
// searching
// ---------------------------------------------------------------------------

test('search matches document content, not just the title, case-insensitively', function () {
    Document::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->member->id,
        'title' => 'Plain title',
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'UniqueZebra inside', 'styles' => []]]]],
    ]);

    $this->actingAs($this->member)
        ->get('/dashboard/documents?search=uniquezebra')
        ->assertInertia(fn (Assert $page) => $page->where('documents.data.0.title', 'Plain title'));

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/documents?search=UNIQUEZEBRA")
        ->assertInertia(fn (Assert $page) => $page->where('documents.data.0.title', 'Plain title'));
});

test('a content hit returns a snippet, a title-only hit does not', function () {
    Document::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->member->id,
        'title' => 'Snippet doc',
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => str_repeat('filler ', 50).'needle in the middle '.str_repeat('filler ', 50), 'styles' => []]]]],
    ]);

    Document::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->member->id,
        'title' => 'needle title only',
        'content' => [],
    ]);

    $response = $this->actingAs($this->member)->get('/dashboard/documents?search=needle');

    $response->assertInertia(function (Assert $page) {
        $docs = collect($page->toArray()['props']['documents']['data']);

        $withSnippet = $docs->firstWhere('title', 'Snippet doc');
        expect($withSnippet['snippet'])->toContain('needle');

        $titleOnly = $docs->firstWhere('title', 'needle title only');
        expect($titleOnly['snippet'])->toBeNull();
    });
});

test('snippet is null when no search is active', function () {
    Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->get('/dashboard/documents')
        ->assertInertia(fn (Assert $page) => $page->where('documents.data.0.snippet', null));
});

test('search never leaks inaccessible documents', function () {
    Document::factory()->personal()->create([
        'created_by' => $this->admin->id,
        'title' => 'Secret note',
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'confidential payload', 'styles' => []]]]],
    ]);

    $this->actingAs($this->member)
        ->get('/dashboard/documents?search=confidential')
        ->assertInertia(fn (Assert $page) => $page->count('documents.data', 0));
});

// ---------------------------------------------------------------------------
// backfill
// ---------------------------------------------------------------------------

test('the backfill command fills search_text without touching updated_at', function () {
    $document = Document::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->member->id,
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'backfilled body', 'styles' => []]]]],
    ]);

    Document::withoutEvents(fn () => Document::where('id', $document->id)->update(['search_text' => null]));
    $originalUpdatedAt = $document->refresh()->updated_at;

    $this->travel(1)->days();
    Artisan::call('documents:backfill-search-text');

    $document->refresh();
    expect($document->search_text)->toContain('backfilled body');
    expect($document->updated_at->equalTo($originalUpdatedAt))->toBeTrue();
});
