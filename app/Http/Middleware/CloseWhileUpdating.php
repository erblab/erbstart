<?php

namespace App\Http\Middleware;

use App\Support\DatabaseState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While the database does not belong to this version of the program, nobody may write into it. The start page does not
 * come this way, so it goes on working.
 */
class CloseWhileUpdating
{
    public function __construct(private readonly DatabaseState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->state->fits()) {
            return $next($request);
        }

        return response()->view('closed', status: 503, headers: ['Retry-After' => '60', 'Cache-Control' => 'no-store']);
    }
}
