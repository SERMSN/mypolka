<?php

namespace App\Support\Sync;

enum SyncErrorCategory: string
{
    case Credentials = 'credentials';
    case Permission = 'permission';
    case Subscription = 'subscription';
    case RateLimit = 'rate_limit';
    case Server = 'server';
    case Network = 'network';
    case Request = 'request';
    case Unknown = 'unknown';

    public function label(): string
    {
        return __('mypolka.sync.error_categories.'.$this->value);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Credentials, self::Permission, self::Server, self::Network => 'error',
            self::Subscription, self::RateLimit => 'warning',
            self::Request => 'info',
            self::Unknown => 'gray',
        };
    }

    public static function classify(?int $status, string $message, ?string $method = null): self
    {
        $message = mb_strtolower(trim($message));
        $method = mb_strtolower((string) $method);

        if ($status === 401) {
            return self::Credentials;
        }

        if ($status === 403) {
            if (str_contains($message, 'subscription')
                || str_contains($message, 'premium')
                || str_contains($message, 'reviews_subscription_required')) {
                return self::Subscription;
            }

            if ((str_contains($message, 'invalid') || str_contains($message, 'wrong'))
                && (str_contains($message, 'key') || str_contains($message, 'client'))) {
                return self::Credentials;
            }

            if (str_contains($message, 'unauthenticated')) {
                return self::Credentials;
            }

            if (str_contains($method, '/review/') || str_contains($method, 'review')) {
                return str_contains($message, 'access')
                    || str_contains($message, 'permission')
                    || str_contains($message, 'forbidden')
                    || str_contains($message, 'denied')
                    || str_contains($message, 'role')
                    ? self::Permission
                    : self::Subscription;
            }

            return self::Permission;
        }

        if ($status === 429) {
            return self::RateLimit;
        }

        if ($status === 0) {
            return self::Network;
        }

        if ($status !== null && $status >= 500) {
            return self::Server;
        }

        if ($status !== null && in_array($status, [400, 404, 409, 422], true)) {
            return self::Request;
        }

        return self::Unknown;
    }

    public static function labelFor(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? self::Unknown->label();
    }

    public static function colorFor(?string $value): string
    {
        return self::tryFrom((string) $value)?->badgeColor() ?? self::Unknown->badgeColor();
    }
}
