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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('create_task')]
#[Description('Creates a task in a project where the person has tasks.manage. The task goes to column_id, or to the first column of status (default todo). Get the column ids and member ids with get_project. Confirm with the person before you create it.')]
#[IsDestructive(false)]
class CreateTask extends ApiTool
{
    protected bool $writes = true;

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('The project uuid.')->required(),
            'title' => $schema->string()->max(255)->required(),
            'description' => $schema->string()->description('HTML (p, ul, li, strong, a) or plain text.'),
            'column_id' => $schema->integer(),
            'status' => $schema->string()->enum(TaskStatus::values()),
            'priority' => $schema->string()->enum(TaskPriority::values())->description('Default medium.'),
            'assigned_to' => $schema->integer()->description('A member id of the project.'),
            'planned_starts_at' => $schema->string()->format('date-time'),
            'planned_ends_at' => $schema->string()->format('date-time'),
            'is_all_day' => $schema->boolean(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->forward($request, [TaskController::class, 'store']);
    }
}
