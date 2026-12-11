<?php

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
            $homeRoute = $user instanceof User ? $user->permittedHomeRouteName() : null;
            $homeLabel = match ($homeRoute) {
                'staff.members.index' => 'Return to Member Roster',
                'staff.members.create' => 'Return to Enroll Member',
                'staff.classifications.index' => 'Return to Classifications',
                'staff.finance.fee-schedules.index' => 'Return to Finance Setup',
                'staff.finance.assessments.index' => 'Return to Assessments & Balances',
                'staff.finance.verifications.index' => 'Return to Payment Verification',
                'staff.finance.payment-submissions.index' => 'Return to Payment Entry',
                'staff.finance.reports.verified-collections' => 'Return to Financial Reports',
                'staff.migration.reconciliation.index' => 'Return to Reconciliation',
                'member.profile.show' => 'Return to My Profile',
                default => $homeRoute !== null ? 'Go to your home page' : null,
            };

            return Inertia::render('errors/forbidden', [
                'accountEmail' => $user instanceof User ? $user->email : null,
                'homeUrl' => $homeRoute !== null ? route($homeRoute, absolute: false) : null,
                'homeLabel' => $homeLabel,
            ])->toResponse($request)->setStatusCode(403);
        });
    })->create();
