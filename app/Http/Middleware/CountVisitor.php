<?php

namespace App\Http\Middleware;

use App\Support\VisitorCounter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CountVisitor
{
    public function __construct(protected VisitorCounter $counter) {}

    /**
     * Count the visitor once the page has been built.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $this->counter->record($request, $response);

        return $response;
    }
}
