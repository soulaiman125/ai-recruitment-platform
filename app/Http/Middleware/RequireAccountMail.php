<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class RequireAccountMail
{
    public static function unavailable(): bool
    {
        return config('mail.default') === 'brevo' && blank(config('mail.mailers.brevo.key'));
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::unavailable()) {
            throw ValidationException::withMessages([
                'email' => 'Email delivery is unavailable in this preview. Please try again later.',
            ]);
        }

        return $next($request);
    }
}
