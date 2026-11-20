<?php

namespace App\Mcp\Tools;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_task')]
#[Description('Changes a task. Send only the fields to change. column_id moves the task to that column and sets its status; a status alone moves it to the first column of that status. Archive with is_archived; tasks cannot be deleted. Confirm with the person before you change it.')]
class UpdateTask extends ApiTool
{
    protected bool $writes = true;

    public function schema(JsonSchema $schema): array
    {
        return [
            'ref' => $schema->string()->description('The task ref, for example 100123.')->required(),
            'title' => $schema->string()->max(255),
            'description' => $schema->string()->description('HTML (p, ul, li, strong, a) or plain text. Replaces the whole description.'),
            'column_id' => $schema->integer(),
            'status' => $schema->string()->enum(TaskStatus::values()),
            'priority' => $schema->string()->enum(TaskPriority::values()),
            'assigned_to' => $schema->integer()->nullable()->description('A member id of the project, or null to unassign.'),
            'planned_starts_at' => $schema->string()->format('date-time')->nullable(),
            'planned_ends_at' => $schema->string()->format('date-time')->nullable(),
            'is_all_day' => $schema->boolean(),
            'is_archived' => $schema->boolean(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate(['ref' => ['required', 'string', 'max:20']]);

        return $this->forward($request, [TaskController::class, 'update'], ['ref' => $request->get('ref')]);
    }
}
