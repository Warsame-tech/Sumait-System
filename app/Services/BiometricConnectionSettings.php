<?php

namespace App\Services;

class BiometricConnectionSettings
{
    /** Configuration guidance only: never a network or hardware connectivity test. */
    public function describe(): array
    {
        $url = (string) (config('biometric.server_url') ?: config('app.url'));
        $parts = parse_url($url);
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        $local = config('biometric.deployment_mode') === 'local';
        $scheme = is_array($parts) ? ($parts['scheme'] ?? '') : '';
        $port = is_array($parts) ? ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)) : null;
        $ip = filter_var($host, FILTER_VALIDATE_IP);
        $publicHost = $host !== '' && $host !== 'localhost' && !str_ends_with($host, '.localhost') &&
            !str_ends_with($host, '.local') && (bool) filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) &&
            ($ip ? (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) : str_contains($host, '.'));
        $localHost = (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (bool) preg_match('/\A(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $host);
        $validOrigin = is_array($parts) && ($local ? ($localHost && in_array($scheme, ['http', 'https'], true)) : ($scheme === 'https' && $publicHost)) &&
            !isset($parts['user']) && !isset($parts['pass']) &&
            !isset($parts['query']) && !isset($parts['fragment']) && in_array($parts['path'] ?? '', ['', '/'], true) &&
            $port >= 1 && $port <= 65535;

        return [
            'server_mode' => 'ADMS',
            'deployment_mode' => $local ? 'local' : 'internet',
            'settings_available' => $validOrigin,
            'enable_domain_name' => $validOrigin ? ($ip ? 'OFF' : 'ON') : null,
            'server_address' => $validOrigin ? $host : null,
            'server_port' => $validOrigin ? $port : null,
            'transport' => $local ? 'Local network; current receiver still requires HTTPS and validated client identity' : 'HTTPS with validated device client certificate',
            'status' => $validOrigin ? 'Proposed settings only — transport security and real device remain unverified' : ($local ? 'BLOCKED — configure this ERP computer’s reachable private LAN address, not localhost' : 'BLOCKED — configure a deployed public HTTPS receiver origin'),
            'port_note' => '8081 is an observed device setting, not proof of HTTP or HTTPS support. Use only the deployed TLS listener port verified with this firmware.',
            'dns_note' => 'For a hostname, obtain a working DNS resolver from the hospital network administrator. Do not use 0.0.0.0 as the DNS resolver or server address.',
            'network_note' => 'Verify the active Ethernet or Wi-Fi interface, its unique IP, subnet and gateway. Do not assume the Ethernet values apply while Wi-Fi is active.',
            'security_note' => $local ? 'No public domain or port forwarding is needed. HTTP address configuration does not bypass receiver authentication: HTTPS/client identity or a separately reviewed authenticated network design is still required before reception.' : 'Do not apply public settings until firmware HTTPS/client-certificate support and the protected ingress are verified. HTTP-only firmware remains blocked for direct public internet reception.',
        ];
    }
}
