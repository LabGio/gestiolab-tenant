<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAuthenticated
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        // Allow the login page and login submission to be accessed without authentication
        if ($request->routeIs('login') || $request->is('login')) {
            return $next($request);
        }

        // Worker portal has its own auth flow and guard
        if ($request->is('wo') || $request->is('wo/*')) {
            return $next($request);
        }

        if (Auth::check()) {
            return $next($request);
        }

        return redirect()->route('login')->with('error', 'Devi effettuare il login per accedere a questa pagina.');
    }
}
