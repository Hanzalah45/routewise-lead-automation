<?php

namespace App\Services\Connectors;

/**
 * Routewise's servers call the web address an admin types, so that address must never reach back into a private network (internal services, cloud metadata,
 * localhost). Rules: https only, no user name or password in it, an ordinary port, and every address the name resolves to must be a public one.
 * The check runs when the address is saved AND again at every send, and the send is pinned to the address that was checked, so a name that later
 * points somewhere private is refused.
 */
class SafeUrl
{
    /** Tests replace this to avoid real DNS: fn (string $host): list<string> of IP addresses. */
    public static $resolver = null;

    /** @return string|null why the address is not allowed, or null when it is fine */
    public static function problem(string $url): ?string
    {
        return self::inspect($url)['problem'];
    }

    /** @return array{problem:?string, host:?string, port:int, ips:list<string>} */
    public static function inspect(string $url): array
    {
        $fail = fn (string $why) => ['problem' => $why, 'host' => null, 'port' => 443, 'ips' => []];
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 500 || preg_match('/[\s\x00-\x1F<>"\'\\\\]/u', $url)) {
            return $fail('That is not a usable web address.');
        }
        $p = parse_url($url);
        if (! is_array($p) || ($p['scheme'] ?? '') !== 'https' || blank($p['host'] ?? null)) {
            return $fail('The address must start with https://');
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return $fail('The address must not contain a user name or password.');
        }
        $port = (int) ($p['port'] ?? 443);
        if (! in_array($port, [443, 8443], true)) {
            return $fail('Only the normal secure port is allowed.');
        }
        $host = strtolower(trim((string) $p['host'], '[]'));
        if (! str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP)) {
            return $fail('Use a full web address with a domain name.');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if (! $ips) {
            return $fail('We could not find that web address. Check the spelling.');
        }
        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                return $fail('That address points inside a private network, which is not allowed.');
            }
        }

        return ['problem' => null, 'host' => $host, 'port' => $port, 'ips' => $ips];
    }

    public static function isPublic(string $ip): bool
    {
        if (stripos($ip, '::ffff:') === 0) {   // an IPv4 address written the IPv6 way: judge the IPv4 part
            $ip = substr($ip, 7);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && self::inCidr($ip, [['100.64.0.0', 10], ['198.18.0.0', 15], ['192.0.0.0', 24], ['192.0.2.0', 24], ['198.51.100.0', 24], ['203.0.113.0', 24]])) {
            return false;   // shared (carrier-grade NAT), benchmarking and documentation ranges: never a public website
        }

        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && ! in_array($ip, ['0.0.0.0', '::', '::1'], true);
    }

    /** @param list<array{0:string,1:int}> $ranges */
    private static function inCidr(string $ip, array $ranges): bool
    {
        $n = ip2long($ip);
        foreach ($ranges as [$base, $bits]) {
            $mask = -1 << (32 - $bits);
            if (($n & $mask) === (ip2long($base) & $mask)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver) {
            return array_values((self::$resolver)($host));
        }
        $ips = [];
        foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $r) {
            $ips[] = $r['ip'] ?? $r['ipv6'] ?? null;
        }

        return array_values(array_filter($ips));
    }
}
