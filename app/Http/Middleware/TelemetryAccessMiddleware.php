<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TelemetryAccessMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment(['local', 'testing'])) {
            return $next($request);
        }

        $expected = trim((string) config('travel.telemetry_token', ''));
        $provided = (string) ($request->header('X-Telemetry-Token') ?? $request->query('token', ''));

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            abort(403, 'Telemetry access requires a valid TELEMETRY_ACCESS_TOKEN in production.');
        }

        return $next($request);
    }
}

