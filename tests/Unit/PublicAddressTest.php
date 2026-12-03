<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt\Tests\Unit;

use IndianOpinion\FeaturedFromPrompt\Downloader;
use IndianOpinion\FeaturedFromPrompt\PublicAddress;
use PHPUnit\Framework\TestCase;

/**
 * Case 38: the address tables behind the download checks.
 */
final class PublicAddressTest extends TestCase
{
    /** One or more addresses per refused range, both edges where cheap. */
    private const REFUSED = [
            // IPv4.
            '0.0.0.0', '0.255.255.255',
            '10.0.0.0', '10.255.255.255',
            '100.64.0.0', '100.64.0.1', '100.127.255.255',
            '127.0.0.1', '127.255.255.255',
            '169.254.0.0', '169.254.169.254', '169.254.255.255',
            '172.16.0.0', '172.31.255.255',
            '192.0.0.0', '192.0.0.170', '192.0.0.255',
            '192.0.2.0', '192.0.2.255',
            '192.88.99.0', '192.88.99.1', '192.88.99.255',
            '192.168.0.0', '192.168.255.255',
            '198.18.0.0', '198.18.0.1', '198.19.255.255',
            '198.51.100.0', '198.51.100.255',
            '203.0.113.0', '203.0.113.255',
            '224.0.0.0', '224.0.0.1', '239.255.255.255',
            '240.0.0.0', '255.255.255.255',
            // IPv6.
            '::',
            '::1',
            '64:ff9b:1::', '64:ff9b:1:ffff:ffff:ffff:ffff:ffff',
            '100::', '100::ffff:ffff:ffff:ffff',
            '2001::', '2001:1ff:ffff:ffff:ffff:ffff:ffff:ffff',
            '2001:db8::', '2001:db8:ffff:ffff:ffff:ffff:ffff:ffff',
            '2002::', '2002:a9fe:a9fe::1', '2002:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            '3fff::', '3fff:fff:ffff:ffff:ffff:ffff:ffff:ffff',
            '5f00::', '5f00:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            'fc00::', 'fd00::1', 'fdff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            'fe80::', 'fe80::1', 'febf:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            'fec0::', 'feff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            'ff00::', 'ff02::1', 'ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
            // IPv4 inside IPv6: mapped, compatible, NAT64.
            '::ffff:127.0.0.1', '::ffff:a9fe:a9fe', '::FFFF:10.0.0.1', '::ffff:0:0',
            '::127.0.0.1', '::a9fe:a9fe', '::10.0.0.1',
            '64:ff9b::a9fe:a9fe', '64:ff9b::192.168.1.1', '64:ff9b::100.64.0.1',
    ];

    private const PUBLIC = [
            '93.184.216.34', '8.8.8.8', '1.1.1.1',
            '100.128.0.1', '100.63.255.255', '172.32.0.1', '172.15.255.255',
            '192.0.1.1', '192.88.98.255', '198.17.255.255', '198.20.0.0', '223.255.255.255',
            '2606:2800:220:1:248:1893:25c8:1946', '2001:4860:4860::8888', '2001:200::1',
            '64:ff9b:2::1', '3fff:1000::1', '101::1',
            '::ffff:8.8.8.8', '::ffff:5db8:d822', '::8.8.8.8', '64:ff9b::8.8.8.8', '64:ff9b::5db8:d822',
    ];

    private const GARBAGE = [
            '', ' ', 'example.com', 'localhost', '[::1]', '8.8.8.8 ', ' 8.8.8.8', '8.8.8', '8.8.8.8.8',
            '256.1.1.1', '010.0.0.1', '0x7f.0.0.1', '2130706433', 'fe80::1%eth0', '::ffff:999.0.0.1',
            '2001:db8::/32', ':::', 'gggg::1', '8.8.8.8/32', "8.8.8.8\0",
    ];

    public function test_refused_ranges(): void
    {
        foreach (self::REFUSED as $ip) {
            $this->assertFalse(PublicAddress::is_public($ip), $ip);
            $this->assertTrue(Downloader::is_private_host($ip), $ip);
            $this->assertTrue(Downloader::is_private_host('[' . $ip . ']'), $ip);
        }
    }

    public function test_public_addresses(): void
    {
        foreach (self::PUBLIC as $ip) {
            $this->assertTrue(PublicAddress::is_public($ip), $ip);
            $this->assertFalse(Downloader::is_private_host($ip), $ip);
        }
    }

    public function test_anything_that_is_not_an_ip_literal_is_not_public(): void
    {
        foreach (self::GARBAGE as $value) {
            $this->assertFalse(PublicAddress::is_public($value), var_export($value, true));
        }
    }
}
