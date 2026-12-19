<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class RequireAccountMail
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('mail.default') === 'brevo' && blank(config('mail.mailers.brevo.key'))) {
            throw ValidationException::withMessages([
                'email' => 'Email delivery is unavailable in this preview. Please try again later.',
            ]);
        }

        return $next($request);
    }
}
