<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Dark by default: a white frame competes with every photograph in
        // it. Read from the cookie first, so a member who chose light or
        // system keeps it -- this only decides what a first visit gets.
        View::share('appearance', $request->cookie('appearance') ?? 'dark');

        return $next($request);
    }
}
