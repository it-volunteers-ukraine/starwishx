<?php

declare(strict_types=1);

namespace Shared\Http;

/**
 * Client IP resolution with opt-in trusted-proxy support.
 *
 * Defaults to $_SERVER['REMOTE_ADDR'] — the only always-accurate source for
 * direct connections. Forwarded-for headers (X-Forwarded-For, CF-Connecting-IP,
 * etc.) are trivially spoofable on direct connections and are honored ONLY
 * when the operator explicitly opts in.
 *
 * OPERATOR SETUP — pick the preset matching your infra in wp-config.php:
 *
 *     Direct origin (default — safe, no config needed):
 *     nothing to do
 *
 *     Behind Cloudflare:
 *     define('STARWISHX_TRUSTED_PROXY', 'cloudflare');
 *
 *     Behind nginx / ALB / standard reverse proxy:
 *     define('STARWISHX_TRUSTED_PROXY', 'standard');
 *
 *     Custom header (Akamai True-Client-IP, Fastly, etc.) — pass the raw
 *     $_SERVER key:
 *     define('STARWISHX_TRUSTED_PROXY', 'HTTP_TRUE_CLIENT_IP');
 *
 * SECURITY MODEL — defining the constant is an operator attestation that the
 * site ONLY accepts traffic through the named proxy. If the origin is reachable
 * directly (bypassing the proxy), an attacker can forge the forwarded header
 * and evade rate limiting. Firewall the origin to the proxy's published IP
 * ranges to close that gap; this class does not verify proxy origin itself.
 *
 * X-Forwarded-For is read from the RIGHT: nginx ($proxy_add_x_forwarded_for)
 * and ALB append the peer they saw to whatever the client sent, so only the
 * last entry was written by the trusted proxy - the first one is the client's
 * own text. Every candidate must parse as an IP; anything else falls back to
 * REMOTE_ADDR, so a garbage header can't mint a fresh rate-limit bucket.
 *
 * The `starwishx/client_ip` filter runs after the preset and can override for
 * advanced cases (CIDR-verified Cloudflare, multi-hop proxy chains, etc.).
 */
final class ClientIp
{
    /** Read REMOTE_ADDR directly. Default when the constant is unset. */
    public const string PROXY_NONE = 'none';

    /** Trust CF-Connecting-IP. Use behind Cloudflare. */
    public const string PROXY_CLOUDFLARE = 'cloudflare';

    /** Trust the last (proxy-appended) X-Forwarded-For entry. Use behind nginx / ALB / one standard LB. */
    public const string PROXY_STANDARD = 'standard';

    public static function resolve(): string
    {
        $mode = defined('STARWISHX_TRUSTED_PROXY')
            ? (string) constant('STARWISHX_TRUSTED_PROXY')
            : self::PROXY_NONE;

        return (string) apply_filters('starwishx/client_ip', self::fromServer($_SERVER, $mode));
    }

    /**
     * The client IP from server variables under one proxy mode. Pure: resolve()
     * hands it $_SERVER and the constant, tests hand it arrays.
     *
     * @param array<string, mixed> $server $_SERVER or a stand-in.
     */
    public static function fromServer(array $server, string $mode): string
    {
        $default = self::validIp($server['REMOTE_ADDR'] ?? null) ?? '0.0.0.0';

        $candidate = match ($mode) {
            self::PROXY_NONE       => $default,
            self::PROXY_CLOUDFLARE => $server['HTTP_CF_CONNECTING_IP'] ?? null,
            self::PROXY_STANDARD   => self::lastForwardedFor($server),
            // Any other value is treated as a raw $_SERVER key so vendors
            // beyond the built-in presets (Akamai, Fastly, custom LBs) work
            // without a code change here.
            default => $server[$mode] ?? null,
        };

        return self::validIp($candidate) ?? $default;
    }

    /**
     * The entry the trusted proxy appended: the last one, never the first.
     *
     * @param array<string, mixed> $server
     */
    private static function lastForwardedFor(array $server): ?string
    {
        $xff = (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($xff === '') {
            return null;
        }

        $entries = explode(',', $xff);

        return trim((string) end($entries));
    }

    private static function validIp(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $ip = filter_var(trim($value), FILTER_VALIDATE_IP);

        return is_string($ip) ? $ip : null;
    }
}
