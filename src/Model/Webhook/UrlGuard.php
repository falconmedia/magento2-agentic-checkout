<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Webhook;

/**
 * Accepts only HTTPS URLs whose host is a public address, to keep webhook delivery away from internal networks.
 */
class UrlGuard
{
    private const DENIED_RANGES = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/32', '2001:db8::/32',
        '2002::/16', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    /**
     * Checks scheme, credentials, port and literal IP hosts without a DNS lookup.
     *
     * @param string $url
     * @return bool
     */
    public function isAcceptableSyntax(string $url): bool
    {
        $parts = parse_url($url); // phpcs:ignore Magento2.Functions.DiscouragedFunction
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = trim($parts['host'], '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicAddress($host);
        }

        return strcasecmp($host, 'localhost') !== 0 && !str_ends_with(strtolower($host), '.localhost');
    }

    /**
     * Whether the address is a routable public address, including the IPv4 address embedded in IPv6 forms.
     *
     * @param string $ip
     * @return bool
     */
    public function isPublicAddress(string $ip): bool
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP) !== false ? inet_pton($ip) : false;
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 16) {
            $embedded = $this->embeddedIpv4($packed);
            if ($embedded !== null && !$this->isPublicAddress($embedded)) {
                return false;
            }
        }
        foreach (self::DENIED_RANGES as $range) {
            if ($this->inRange($packed, $range)) {
                return false;
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * Extracts the IPv4 address from IPv4-mapped, IPv4-compatible, NAT64 and 6to4 addresses.
     *
     * @param string $packed 16 byte address
     * @return string|null
     */
    private function embeddedIpv4(string $packed): ?string
    {
        $head = substr($packed, 0, 12);
        $mapped = str_repeat("\0", 10) . "\xff\xff";
        if ($head === $mapped || substr($packed, 0, 12) === str_repeat("\0", 12)) {
            return (string)inet_ntop(substr($packed, 12, 4));
        }
        if (substr($packed, 0, 12) === (string)inet_pton('64:ff9b::')) {
            return (string)inet_ntop(substr($packed, 12, 4));
        }
        if (substr($packed, 0, 2) === "\x20\x02") {
            return (string)inet_ntop(substr($packed, 2, 4));
        }

        return null;
    }

    /**
     * Whether a packed address lies inside a CIDR range of the same family.
     *
     * @param string $packed
     * @param string $cidr
     * @return bool
     */
    private function inRange(string $packed, string $cidr): bool
    {
        [$network, $bits] = explode('/', $cidr);
        $base = (string)inet_pton($network);
        if (strlen($base) !== strlen($packed)) {
            return false;
        }
        $bits = (int)$bits;
        $bytes = intdiv($bits, 8);
        if (substr($packed, 0, $bytes) !== substr($base, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xff << (8 - $rest)) & 0xff;

        return (ord($packed[$bytes]) & $mask) === (ord($base[$bytes]) & $mask);
    }

    /**
     * Returns one public address to pin the connection to, or null when the host resolves to a non-public address.
     *
     * @param string $url
     * @return string|null
     */
    public function resolvePublicAddress(string $url): ?string
    {
        if (!$this->isAcceptableSyntax($url)) {
            return null;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $host = trim((string)parse_url($url, PHP_URL_HOST), '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }
        $records = array_merge($this->lookup($host, DNS_A), $this->lookup($host, DNS_AAAA));
        $addresses = [];
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($address === null || !$this->isPublicAddress($address)) {
                return null;
            }
            $addresses[] = $address;
        }

        return $addresses[0] ?? null;
    }

    /**
     * Returns DNS records of one type, or an empty list when the lookup fails.
     *
     * @param string $host
     * @param int $type
     * @return array
     */
    private function lookup(string $host, int $type): array
    {
        set_error_handler(static fn(): bool => true); // phpcs:ignore Magento2.Functions.DiscouragedFunction
        try {
            $records = dns_get_record($host, $type); // phpcs:ignore Magento2.Functions.DiscouragedFunction
        } finally {
            restore_error_handler();
        }

        return is_array($records) ? $records : [];
    }
}
