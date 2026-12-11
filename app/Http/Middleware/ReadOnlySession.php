<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\NullSessionHandler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a slow read-only request from writing its session back.
 *
 * StartSession saves the whole session when the request ends, as it was read when the request
 * began. A dashboard section that takes 15 s to build would therefore undo whatever a concurrent
 * request stored meanwhile -- a period switch posted while the leaderboard loads came back as the
 * old period. A route under this middleware may read the session but never writes it: once the
 * response exists the store is pointed at a handler that discards the write.
 *
 * Only for routes that change nothing in the session. It has to run inside StartSession (any route
 * middleware does), and after the permission middleware, so a refusal still flashes its message.
 */
class ReadOnlySession
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->hasSession()) {
            $request->session()->setHandler(new NullSessionHandler);
        }

        return $response;
    }
}
