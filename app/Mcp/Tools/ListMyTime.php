<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\TimeController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_my_time')]
#[Description('The time the person logged between from and to (default: this month up to today), on tasks and without a task, with the total in minutes.')]
#[IsReadOnly]
class ListMyTime extends ApiTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->description('The first day, YYYY-MM-DD.'),
            'to' => $schema->string()->format('date')->description('The last day, YYYY-MM-DD.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->forward($request, [TimeController::class, 'index']);
    }
}
