<?php

use App\Http\Middleware\EnsureMemberAccountNotClosed;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            EnsureMemberAccountNotClosed::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (SymfonyResponse $response, Throwable $exception, Request $request): SymfonyResponse {
            if ($response->getStatusCode() !== 403) {
                return $response;
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            if (Inertia::getShared('auth') === null) {
                $inertiaMiddleware = app(HandleInertiaRequests::class);
                Inertia::version(fn (): ?string => $inertiaMiddleware->version($request));
                Inertia::setRootView('app');
                Inertia::share($inertiaMiddleware->share($request));
            }

            $user = $request->user();
            $user = $user instanceof User ? $user : null;
            $homeRoute = $user?->permittedHomeRouteName();
            $homeLabel = $user?->permittedHomeLabel();

            return Inertia::render('errors/forbidden', [
                'accountEmail' => $user?->email,
                'homeUrl' => $homeRoute !== null ? route($homeRoute, absolute: false) : null,
                'homeLabel' => $homeLabel !== null ? 'Return to '.$homeLabel : null,
            ])->toResponse($request)->setStatusCode(403);
        });
    })->create();
