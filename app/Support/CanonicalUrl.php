<?php

namespace App\Support;

use LogicException;

class CanonicalUrl
{
    public function route(string $name, array $parameters = []): string
    {
        $baseUrl = rtrim((string) config('app.url'), '/');
        $parts = parse_url($baseUrl);

        if (! is_array($parts)
            || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || empty($parts['host'])
            || (app()->environment('production') && ($parts['scheme'] ?? null) !== 'https')) {
            throw new LogicException('APP_URL must be a valid canonical HTTP URL and must use HTTPS in production.');
        }

        return $baseUrl.route($name, $parameters, absolute: false);
    }
}
