<?php
namespace App\Support;
use Symfony\Component\HttpFoundation\IpUtils;

class NetworkScope {
    public static function normalize(string $ip): ?string {
        if (!filter_var($ip,FILTER_VALIDATE_IP)) return null;
        $binary=inet_pton($ip);
        if ($binary===false) return null;
        // Normalize IPv4-mapped IPv6 addresses, so they cannot bypass IPv4 scope.
        if (strlen($binary)===16 && substr($binary,0,12)===str_repeat(chr(0),10).chr(255).chr(255)) $binary=substr($binary,12);
        return inet_ntop($binary) ?: null;
    }
    public static function allows(string $ip): bool {
        $ip=self::normalize($ip);
        if ($ip===null || IpUtils::checkIp($ip,'192.0.2.0/24')) return false;
        foreach (config('netpulse.allowed_cidrs', []) as $cidr) {
            try { if (IpUtils::checkIp($ip, $cidr)) return true; }
            catch (\Throwable) { /* invalid configured range */ }
        }
        return false;
    }
    public static function discoveryHosts(string $cidr): array {
        if (!preg_match('/^([^\/]+)\/(\d{1,2})$/', $cidr, $m) || !filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new \InvalidArgumentException('Utilisez un réseau IPv4 au format CIDR.');
        }
        $prefix = (int)$m[2];
        if ($prefix < 24 || $prefix > 32) throw new \InvalidArgumentException('Une découverte est limitée à un /24 (256 adresses) ou plus petit.');
        $size = 2 ** (32-$prefix);
        $start = intdiv((int)sprintf('%u', ip2long($m[1])), $size)*$size;
        $hosts = [];
        for ($offset=0; $offset<$size; $offset++) {
            $ip = long2ip($start+$offset);
            if (!self::allows($ip)) throw new \InvalidArgumentException('Cette plage sort des réseaux autorisés.');
            if ($prefix <= 30 && ($offset === 0 || $offset === $size-1)) continue;
            $hosts[] = $ip;
        }
        return $hosts;
    }
}
