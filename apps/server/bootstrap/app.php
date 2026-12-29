<?php

use App\Http\Middleware\ApiBaseline;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Wr\Core\Domain\DomainRuleException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (): ?string => null);
        $middleware->prependToGroup('api', ApiBaseline::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->dontReport(DomainRuleException::class);
        $exceptions->render(fn (DomainRuleException $exception) => response()->json([
            'message' => $exception->translated(),
            'code' => $exception->key,
        ], 422));
        $exceptions->render(fn (AuthenticationException $exception) => response()->json([
            'message' => __('server.errors.unauthenticated'),
        ], 401));
    })->create();
