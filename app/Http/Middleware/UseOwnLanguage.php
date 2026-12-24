<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Languages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The screens in the language the user has chosen. If its file has gone or is spoiled, in that of the installation.
 */
class UseOwnLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->locale !== null && in_array($user->locale, Languages::available(), true)) {
            app()->setLocale($user->locale);
        }

        return $next($request);
    }
}
