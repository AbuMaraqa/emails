<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \Modules\Core\Http\Middleware\SetRouteLocale::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));

        // Live checks of a form (Laravel Precognition): the request is validated, the controller never
        // runs. Every route that writes carries it, with a limit of its own (AppServiceProvider).
        $middleware->group('live', [
            \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            'throttle:live-checks',
        ]);

        $middleware->alias([
            'active' => \App\Http\Middleware\EnsureActiveUser::class,
            'staff' => \App\Http\Middleware\EnsureStaff::class,
            'company' => \App\Http\Middleware\SetCurrentCompany::class,
            'employee' => \App\Http\Middleware\EnsureEmployee::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The API answers JSON even when the caller does not ask for it.
        $exceptions->shouldRenderJsonWhen(fn (\Illuminate\Http\Request $request, \Throwable $e) => $request->is('api/*') || $request->expectsJson());

        // HTML requests: errors render inside the app, in the current language, with no stack
        // trace outside debug mode. 422 and redirects keep their normal handling.
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $e, \Illuminate\Http\Request $request) {
            $status = $response->getStatusCode();

            // Another program reads it: never a trace or a query, not even in debug mode.
            if ($request->is('api/*') && $status === 500) {
                return response()->json(['message' => 'Server Error'], 500);
            }

            if ($request->expectsJson() || $request->is('api/*', 'media/signature/*') || ! in_array($status, [403, 404, 419, 429, 500, 503], true)
                || (config('app.debug') && $status === 500)) {
                return $response;
            }

            return \Inertia\Inertia::render('Errors/Error', [
                'status' => $status,
                'home' => url('/'),
                // Only our own plain explanation: any other exception's message stays on the server.
                'message' => $e instanceof \App\Exceptions\CompanySuspendedException ? $e->getMessage() : null,
            ])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
