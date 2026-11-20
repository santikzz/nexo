<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\MeController;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_context')]
#[Description("Call this first. Returns the person you act for, whether this token can make changes, today's date in their time zone, and every project they can open (uuid, name, their permissions in it).")]
#[IsReadOnly]
class GetContext extends ApiTool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->forward($request, [MeController::class, 'show']);
    }
}
