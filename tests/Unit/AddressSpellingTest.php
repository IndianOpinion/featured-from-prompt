<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt\Tests\Unit;

use IndianOpinion\FeaturedFromPrompt\CheckFailed;
use IndianOpinion\FeaturedFromPrompt\Downloader;
use IndianOpinion\FeaturedFromPrompt\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Case 38: every literal spelling of a refused address is refused by the
 * plugin's own URL check, before any request and without help from DNS.
 * The base test case installs a resolver that returns nothing, so these
 * tests see only the literal check.
 */
final class AddressSpellingTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function refused(): array
    {
        return [
            // Hex, with letters. These slipped past the old "[0-9.x]" test.
            'hex dotted' => ['0x7f.0.0.1'],
            'hex dotted upper case' => ['0X7F.0.0.1'],
            'hex one part' => ['0x7f000001'],
            'hex two parts' => ['0x7f.1'],
            'hex three parts' => ['0x7f.0.1'],
            'hex ten net' => ['0xa.0.0.1'],
            'hex metadata address' => ['0xa9.0xfe.0xa9.0xfe'],
            'hex private class C' => ['0xc0.0xa8.0x1.0x1'],
            'hex with no letters' => ['0x10.0.0.1'],
            // Octal.
            'octal dotted' => ['0177.0.0.1'],
            'octal two parts' => ['0177.1'],
            'octal one part' => ['017700000001'],
            'octal leading zero, three digits' => ['010.0.0.1'],
            'octal zeros' => ['00.0.0.0'],
            // Decimal integer and short forms.
            'decimal integer loopback' => ['2130706433'],
            'decimal integer private' => ['3232235777'],
            'decimal integer ten net' => ['167772161'],
            'short loopback' => ['127.1'],
            'short loopback three parts' => ['127.0.1'],
            'short ten net' => ['10.1'],
            // Mixed bases.
            'hex then octal' => ['0x7f.0.0.01'],
            'octal then hex' => ['0177.0x0.0.1'],
            'decimal then hex' => ['127.0x0.0.1'],
            'hex, decimal, octal' => ['0x7f.1.0.01'],
            // A trailing dot.
            'dotted decimal, trailing dot' => ['127.0.0.1.'],
            'hex, trailing dot' => ['0x7f.0.0.1.'],
            // IPv4-mapped IPv6, every spelling.
            'mapped dotted' => ['[::ffff:127.0.0.1]'],
            'mapped hex' => ['[::ffff:7f00:1]'],
            'mapped hex, padded' => ['[::ffff:7f00:0001]'],
            'mapped uncompressed dotted' => ['[0:0:0:0:0:ffff:127.0.0.1]'],
            'mapped uncompressed dotted, upper case' => ['[0:0:0:0:0:FFFF:127.0.0.1]'],
            'mapped uncompressed hex' => ['[0:0:0:0:0:ffff:7f00:1]'],
            'mapped fully padded' => ['[0000:0000:0000:0000:0000:ffff:7f00:0001]'],
            'mapped metadata address' => ['[::ffff:a9fe:a9fe]'],
            'mapped private' => ['[::ffff:10.0.0.1]'],
            // IPv4 in other IPv6 forms.
            'compatible' => ['[::127.0.0.1]'],
            'NAT64' => ['[64:ff9b::7f00:1]'],
            // Not an IP literal, but not a host name either.
            'mapped with a hex IPv4 tail' => ['[::ffff:0x7f.0.0.1]'],
            'link-local with a zone' => ['[fe80::1%25eth0]'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function allowed(): array
    {
        return [
            'name' => ['images.example'],
            'name of hex letters' => ['cafe.de'],
            'name of hex letters, deeper' => ['deadbeef.face.example'],
            'name starting 0x' => ['0x7f.example'],
            'name with digits' => ['1e100.net'],
            'numeric labels, then a name' => ['127.0.0.1.example'],
            'public dotted decimal' => ['8.8.8.8'],
            'public mapped dotted' => ['[::ffff:8.8.8.8]'],
            'public mapped hex' => ['[::ffff:808:808]'],
            'public IPv6' => ['[2001:4860:4860::8888]'],
        ];
    }

    #[DataProvider('refused')]
    public function test_refused_spelling(string $host): void
    {
        $this->assertTrue(Downloader::is_private_host($host), $host);
        $this->expectException(CheckFailed::class);
        $this->expectExceptionMessage('private address');
        Downloader::check_url('https://' . $host . '/x.png', []);
    }

    #[DataProvider('allowed')]
    public function test_allowed_host(string $host): void
    {
        $this->assertFalse(Downloader::is_private_host($host), $host);
        $this->assertFalse(Downloader::check_url('https://' . $host . '/x.png', []));
    }
}
