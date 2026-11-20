<?php

namespace App\Mcp\Tools;

use App\Enums\TaskStatus;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_tasks')]
#[Description('Lists the tasks the person can see, newest first, 25 per page. Filter by project, assignee ("me" for the person), status or a word in the title. Archived tasks are left out unless include_archived is true. Use get_task for the description and the time logged.')]
#[IsReadOnly]
class ListTasks extends ApiTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('A project uuid.'),
            'assignee' => $schema->string()->description('"me" or a user id.'),
            'status' => $schema->string()->enum(TaskStatus::values()),
            'search' => $schema->string()->description('A word in the title.')->max(100),
            'include_archived' => $schema->boolean(),
            'page' => $schema->integer()->min(1),
            'per_page' => $schema->integer()->min(1)->max(100),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->forward($request, [TaskController::class, 'index']);
    }
}
