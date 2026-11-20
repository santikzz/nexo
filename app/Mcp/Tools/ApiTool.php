<?php

namespace App\Mcp\Tools;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request as HttpRequest;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An mcp tool that runs one REST api action (App\Http\Controllers\Api), so both
 * surfaces share one validation, one access check and one payload. A write
 * tool is hidden from a read-only token and refuses to run for one. A
 * validation error reaches the agent as the list of messages (laravel/mcp).
 */
abstract class ApiTool extends Tool
{
    protected bool $writes = false;

    public function shouldRegister(Request $request): bool
    {
        return ! $this->writes || (bool) $request->user()?->tokenCan('write');
    }

    /**
     * @param  array{0: class-string, 1: string}  $action
     * @param  array<string, mixed>  $parameters  route parameters of the action, for example ['ref' => '100123']
     */
    protected function forward(Request $request, array $action, array $parameters = []): Response|ResponseFactory
    {
        $user = $request->user();

        if ($this->writes && ! $user?->tokenCan('write')) {
            return Response::error('This token is read-only. Ask the person to create a token with write access.');
        }

        $http = HttpRequest::create('/', $this->writes ? 'POST' : 'GET', $request->all());
        $http->setUserResolver(fn () => $user);

        try {
            $container = Container::getInstance();
            $result = $container->call([$container->make($action[0]), $action[1]], ['request' => $http, ...$parameters]);
        } catch (ModelNotFoundException|NotFoundHttpException) {
            return Response::error('Not found, or you do not have access to it.');
        } catch (AuthorizationException $exception) {
            return Response::error('You are not allowed to do this: '.$exception->getMessage());
        } catch (HttpException $exception) {
            return Response::error($exception->getMessage() ?: 'The request failed.');
        }

        return Response::structured($result);
    }
}
