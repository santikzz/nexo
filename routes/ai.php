<?php

use App\Mcp\Servers\NexoServer;
use Laravel\Mcp\Facades\Mcp;

// the mcp server for agents (Claude Code, Codex, Cursor, Hermes), with a personal access
// token as "Authorization: Bearer". api.access:mcp refuses a web session and a token whose
// owner may no longer use the api; each write tool checks the write ability itself.
Mcp::web('/mcp', NexoServer::class)->middleware(['auth:sanctum', 'api.access:mcp', 'throttle:120,1,mcp']);
