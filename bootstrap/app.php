<?php

use App\Http\Middleware\CloseWhileUpdating;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Places;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

// Some containers and hosts let anyone write every new file. Nobody else has to write ours.
umask(umask() | 0022);

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        health: '/up',
    )
    ->withCommands([__DIR__.'/../app/Console/Commands'])
    ->withMiddleware(function (Middleware $middleware): void {
        // Of what the listed proxies forward only this much is needed. The name and the port of the address come from the
        // request itself, so a visitor cannot send another one along. Which proxies: config/trustedproxy.php.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->append([SecurityHeaders::class, CloseWhileUpdating::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The framework's own JSON error can name a class ("No query results for model [App\Models\...]").
        // The answer only says what kind of error it was; the details are in the log.
        $exceptions->respond(function (Response $response): Response {
            if ($response instanceof JsonResponse && ! config('app.debug') && ! in_array($response->getStatusCode(), [401, 419, 422], true)) {
                $response->setData(['message' => Response::$statusTexts[$response->getStatusCode()] ?? 'Error']);
            }

            return $response;
        });
    })->create();

// In an installation from a package there is no .env here: its settings are with its data.
$settings = Places::settings(dirname(__DIR__));

return $app->useEnvironmentPath(dirname($settings))->loadEnvironmentFrom(basename($settings));
