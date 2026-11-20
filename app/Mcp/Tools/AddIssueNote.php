<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\IssueController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('add_issue_note')]
#[Description('Adds an internal note to an issue (needs issues.internal). Only the team sees it, never the client. There is no tool to reply to a client. Confirm the text with the person first.')]
#[IsDestructive(false)]
class AddIssueNote extends ApiTool
{
    protected bool $writes = true;

    public function schema(JsonSchema $schema): array
    {
        return [
            'ref' => $schema->string()->description('The issue ref, for example 100045.')->required(),
            'body' => $schema->string()->description('HTML (p, ul, li, strong, a) or plain text.')->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate(['ref' => ['required', 'string', 'max:20']]);

        return $this->forward($request, [IssueController::class, 'storeNote'], ['ref' => $request->get('ref')]);
    }
}
