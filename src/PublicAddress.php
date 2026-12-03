<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt;

/**
 * Decide whether an IP literal is a public unicast address, from explicit
 * tables matched on the packed bytes. PHP's FILTER_FLAG_NO_PRIV_RANGE and
 * FILTER_FLAG_NO_RES_RANGE miss shared, benchmarking, multicast, NAT64,
 * 6to4 and several IPv4-in-IPv6 spellings, so they are not used.
 */
final class PublicAddress
{
    /** @var list<array{string, int}> Refused IPv4 ranges: network, prefix length. */
    private const IPV4 = [
        ['0.0.0.0', 8],
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],
        ['192.0.2.0', 24],
        ['192.88.99.0', 24],
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],
        ['198.51.100.0', 24],
        ['203.0.113.0', 24],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
    ];

    /** @var list<array{string, int}> Refused IPv6 ranges: network, prefix length. */
    private const IPV6 = [
        ['::', 128],
        ['::1', 128],
        ['64:ff9b:1::', 48],
        ['100::', 64],
        ['2001::', 23],
        ['2001:db8::', 32],
        ['2002::', 16],
        ['3fff::', 20],
        ['5f00::', 16],
        ['fc00::', 7],
        ['fe80::', 10],
        ['fec0::', 10],
        ['ff00::', 8],
    ];

    /**
     * @var list<array{string, int}> IPv6 ranges that carry an IPv4 address in
     * their last four bytes: IPv4-mapped, IPv4-compatible, NAT64 well-known.
     */
    private const EMBEDS_IPV4 = [
        ['::ffff:0:0', 96],
        ['::', 96],
        ['64:ff9b::', 96],
    ];

    /** True only for a valid IPv4 or IPv6 literal outside every refused range. */
    public static function is_public(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $packed = inet_pton($ip);
        if (!is_string($packed)) {
            return false;
        }
        if (strlen($packed) === 4) {
            return !self::in_table($packed, self::IPV4);
        }
        if (strlen($packed) !== 16) {
            return false;
        }
        if (self::in_table($packed, self::IPV6)) {
            return false;
        }
        if (self::in_table($packed, self::EMBEDS_IPV4)) {
            return !self::in_table(substr($packed, 12), self::IPV4);
        }
        return true;
    }

    /** @param list<array{string, int}> $table */
    private static function in_table(string $packed, array $table): bool
    {
        foreach ($table as [$network, $bits]) {
            $net = inet_pton($network);
            if (is_string($net) && strlen($net) === strlen($packed) && self::matches($packed, $net, $bits)) {
                return true;
            }
        }
        return false;
    }

    /** True when the first $bits bits of $packed equal those of $net. */
    private static function matches(string $packed, string $net, int $bits): bool
    {
        $bytes = intdiv($bits, 8);
        if (strncmp($packed, $net, $bytes) !== 0) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xff << (8 - $rest)) & 0xff;
        return (ord($packed[$bytes]) & $mask) === (ord($net[$bytes]) & $mask);
    }
}
