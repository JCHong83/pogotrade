<?php

namespace App\Support;

/** Website and email domains, normalized for comparison. */
final class Domain
{
    public static function fromUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $host = parse_url(str_contains($url, '://') ? $url : "https://{$url}", PHP_URL_HOST);

        return is_string($host) && $host !== '' ? self::normalize($host) : null;
    }

    public static function fromEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }

        return self::normalize(substr($email, strrpos($email, '@') + 1));
    }

    /** Hosted on a domain many unrelated parties use (see config/claims.php). */
    public static function isShared(?string $domain): bool
    {
        if (! $domain) {
            return true;
        }

        foreach (config('claims.shared_domains') as $shared) {
            if (self::within($domain, $shared)) {
                return true;
            }
        }

        return false;
    }

    /** The same domain, or a subdomain of it (kr.acme.com is within acme.com). */
    public static function within(string $domain, string $parent): bool
    {
        return $domain === $parent || str_ends_with($domain, ".{$parent}");
    }

    private static function normalize(string $host): string
    {
        $host = rtrim(mb_strtolower(trim($host)), '.');

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
