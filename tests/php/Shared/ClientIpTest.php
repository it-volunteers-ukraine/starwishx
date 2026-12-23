<?php

/**
 * ClientIp::fromServer(): behind a proxy only the entry the proxy wrote is
 * trusted, and only when it is an IP. Otherwise REMOTE_ADDR.
 *
 * File: tests/php/Shared/ClientIpTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Shared;

use Shared\Http\ClientIp;
use WP_UnitTestCase;

final class ClientIpTest extends WP_UnitTestCase
{
    private const string PEER = '10.0.0.5';

    /**
     * @return array<string, array{string, array<string, string>, string}>
     */
    public static function cases(): array
    {
        return [
            // nginx/ALB append the peer they saw; the first entry is the client's own text.
            'standard: client-written first entry is ignored' => [ClientIp::PROXY_STANDARD, ['HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.7'], '203.0.113.7'],
            'standard: single entry is the proxy\'s'          => [ClientIp::PROXY_STANDARD, ['HTTP_X_FORWARDED_FOR' => '203.0.113.7'], '203.0.113.7'],
            'standard: IPv6 last entry'                        => [ClientIp::PROXY_STANDARD, ['HTTP_X_FORWARDED_FOR' => '1.2.3.4,2001:db8::1'], '2001:db8::1'],
            'standard: garbage falls back'                     => [ClientIp::PROXY_STANDARD, ['HTTP_X_FORWARDED_FOR' => '1.2.3.4, evil'], self::PEER],
            'standard: no header falls back'                   => [ClientIp::PROXY_STANDARD, [], self::PEER],
            'cloudflare: valid header'                         => [ClientIp::PROXY_CLOUDFLARE, ['HTTP_CF_CONNECTING_IP' => '198.51.100.9'], '198.51.100.9'],
            'cloudflare: non-IP falls back'                    => [ClientIp::PROXY_CLOUDFLARE, ['HTTP_CF_CONNECTING_IP' => 'x' . str_repeat('a', 50)], self::PEER],
            'custom key: valid'                                => ['HTTP_TRUE_CLIENT_IP', ['HTTP_TRUE_CLIENT_IP' => '198.51.100.10'], '198.51.100.10'],
            'custom key: non-IP falls back'                    => ['HTTP_TRUE_CLIENT_IP', ['HTTP_TRUE_CLIENT_IP' => '1.2.3.4; DROP'], self::PEER],
            'none: headers are never read'                     => [ClientIp::PROXY_NONE, ['HTTP_X_FORWARDED_FOR' => '203.0.113.7', 'HTTP_CF_CONNECTING_IP' => '198.51.100.9'], self::PEER],
        ];
    }

    /**
     * @dataProvider cases
     * @param array<string, string> $headers
     */
    public function test_resolves_the_trusted_ip(string $mode, array $headers, string $expected): void
    {
        $this->assertSame($expected, ClientIp::fromServer(['REMOTE_ADDR' => self::PEER] + $headers, $mode));
    }

    public function test_invalid_remote_addr_becomes_the_null_address(): void
    {
        $this->assertSame('0.0.0.0', ClientIp::fromServer(['REMOTE_ADDR' => 'nope'], ClientIp::PROXY_NONE));
        $this->assertSame('0.0.0.0', ClientIp::fromServer([], ClientIp::PROXY_STANDARD));
    }
}
