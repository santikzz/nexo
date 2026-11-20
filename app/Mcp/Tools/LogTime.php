<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\TaskController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('log_time')]
#[Description('Logs minutes the person worked on a task, on spent_on (default today). Confirm the task and the minutes with the person first.')]
#[IsDestructive(false)]
class LogTime extends ApiTool
{
    protected bool $writes = true;

    public function schema(JsonSchema $schema): array
    {
        return [
            'ref' => $schema->string()->description('The task ref, for example 100123.')->required(),
            'minutes' => $schema->integer()->min(1)->max(1440)->required(),
            'spent_on' => $schema->string()->format('date')->description('YYYY-MM-DD, today or earlier.'),
            'note' => $schema->string()->max(255),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate(['ref' => ['required', 'string', 'max:20']]);

        return $this->forward($request, [TaskController::class, 'storeTime'], ['ref' => $request->get('ref')]);
    }
}
