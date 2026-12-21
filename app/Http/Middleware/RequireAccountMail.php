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
        return config('mail.default') === 'brevo' && (blank(config('mail.mailers.brevo.key'))
            || (app()->isProduction() && in_array(config('mail.from.address'), [null, '', 'hello@example.com'], true)));
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->filled('website_url')) {
            throw ValidationException::withMessages(['email' => 'Please submit the form again.']);
        }
        if (self::unavailable()) {
            throw ValidationException::withMessages([
                'email' => 'Email delivery is unavailable in this preview. Please try again later.',
            ]);
        }

        return $next($request);
    }
}
