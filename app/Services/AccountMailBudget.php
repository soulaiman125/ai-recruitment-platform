<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AccountMailBudget
{
    private static function key(string $email): string
    {
        return 'verify:'.hash('sha256', Str::lower(trim($email)));
    }

    public static function waiting(string $email): bool
    {
        return Cache::has(self::key($email));
    }

    public static function release(string $email): void
    {
        Cache::forget(self::key($email));
    }

    public static function reserve(string $email, bool $verification): bool
    {
        $key = $verification ? 'mail:verify' : 'mail:reset';

        return Cache::lock('mail:budget', 10)->block(3, function () use ($key, $email, $verification) {
            $now = now()->getTimestamp();
            $times = array_filter(Cache::get($key, []), fn ($t) => $t > $now - 86400);
            if (count($times) >= ($verification ? 230 : 60)) {
                return false;
            }
            if ($verification && ! Cache::add(self::key($email), true, 86400)) {
                return false;
            }
            $times[] = $now;
            Cache::put($key, array_values($times), 86400);

            return true;
        });
    }
}
