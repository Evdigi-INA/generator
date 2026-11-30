<?php

namespace EvdigiIna\Generator\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TheGeneratorOnlyWorksInTheLocalEnv
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        abort_unless(app()->environment('local'), Response::HTTP_FORBIDDEN, 'Generator only work on local environment');

        return $next($request);
    }
}
