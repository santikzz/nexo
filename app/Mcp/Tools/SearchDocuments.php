<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\DocumentController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_documents')]
#[Description('Finds the documents the person can open (project documents, and personal documents of their own or shared with them) by a word in the title or the text, newest change first, 25 per page. Use get_document for the text.')]
#[IsReadOnly]
class SearchDocuments extends ApiTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('A word in the title or the text.')->max(100),
            'project' => $schema->string()->description('A project uuid.'),
            'page' => $schema->integer()->min(1),
            'per_page' => $schema->integer()->min(1)->max(100),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->forward($request, [DocumentController::class, 'index']);
    }
}
