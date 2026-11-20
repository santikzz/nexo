<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\TaskController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_task')]
#[Description('One task by its ref (the number the app shows as #100123), with its HTML description and the time logged on it.')]
#[IsReadOnly]
class GetTask extends ApiTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'ref' => $schema->string()->description('The task ref, for example 100123.')->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate(['ref' => ['required', 'string', 'max:20']]);

        return $this->forward($request, [TaskController::class, 'show'], ['ref' => $request->get('ref')]);
    }
}
