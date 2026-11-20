<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\ProjectController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_project')]
#[Description('One project: its board columns (use a column id as column_id) and its active members (use a member id as assigned_to).')]
#[IsReadOnly]
class GetProject extends ApiTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('The project uuid, from get_context.')->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate(['project' => ['required', 'string', 'max:64']]);

        return $this->forward($request, [ProjectController::class, 'show'], ['project' => $request->get('project')]);
    }
}
