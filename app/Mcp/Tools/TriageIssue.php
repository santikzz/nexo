<?php

namespace App\Mcp\Tools;

use App\Enums\IssueStatus;
use App\Enums\TaskPriority;
use App\Http\Controllers\Api\IssueController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('triage_issue')]
#[Description('Changes the status, the priority or the assignee of an issue (needs issues.triage). Send only the fields to change. The client sees the new status. Confirm with the person before you change it.')]
class TriageIssue extends ApiTool
{
    protected bool $writes = true;

    public function schema(JsonSchema $schema): array
    {
        return [
            'ref' => $schema->string()->description('The issue ref, for example 100045.')->required(),
            'status' => $schema->string()->enum(IssueStatus::values()),
            'priority' => $schema->string()->enum(TaskPriority::values()),
            'assigned_to' => $schema->integer()->nullable()->description('A member id of the project, or null to unassign.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate(['ref' => ['required', 'string', 'max:20']]);

        return $this->forward($request, [IssueController::class, 'update'], ['ref' => $request->get('ref')]);
    }
}
