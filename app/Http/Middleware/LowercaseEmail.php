<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Emails aren't case sensitive, but the database is. Accounts are stored in lowercase, so sign-up, login and resets look for that. */
class LowercaseEmail
{
    public function handle(Request $request, Closure $next)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        return $next($request);
    }
}
