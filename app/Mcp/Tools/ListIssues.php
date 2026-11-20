<?php

namespace App\Mcp\Tools;

use App\Enums\IssueStatus;
use App\Http\Controllers\Api\IssueController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_issues')]
#[Description('Lists the issues (tickets that clients report) the person can see, newest first, 25 per page. Filter by project, assignee ("me" for the person), status or a word in the title. Use get_issue for the description and the timeline.')]
#[IsReadOnly]
class ListIssues extends ApiTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('A project uuid.'),
            'assignee' => $schema->string()->description('"me" or a user id.'),
            'status' => $schema->string()->enum(IssueStatus::values()),
            'search' => $schema->string()->description('A word in the title.')->max(100),
            'page' => $schema->integer()->min(1),
            'per_page' => $schema->integer()->min(1)->max(100),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->forward($request, [IssueController::class, 'index']);
    }
}
