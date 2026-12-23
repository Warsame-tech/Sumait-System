<?php

namespace App\Services;

use App\Models\BiometricDevice;

class BiometricNetworkProbe
{
    public function test(BiometricDevice $device): array
    {
        $ip = (string) $device->ip_address;
        $port = (int) $device->port;
        $private = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && preg_match('/\A(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $ip);
        if (config('biometric.deployment_mode') !== 'local' || !$private || $port !== 4370) {
            return ['status' => 'BLOCKED', 'message' => 'Network test requires local deployment and a registered private IPv4 device address on TCP port 4370. No connection attempted.', 'adms_verified' => false];
        }
        $started = microtime(true);
        $socket = $this->connect('tcp://'.$ip.':'.$port);
        $reachable = is_resource($socket);
        if ($reachable) fclose($socket);
        return [
            'status' => $reachable ? 'REACHABLE' : 'UNREACHABLE',
            'address' => $ip, 'port' => $port, 'checked_at' => now()->toISOString(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'message' => $reachable ? 'Laravel established a TCP connection to the registered address. No device commands were sent. This does not verify the device identity or ADMS attendance delivery.' : 'Laravel could not establish a TCP connection within 2 seconds. Check device power, active IP/interface, routing and firewall. No device settings were changed.',
            'adms_verified' => false,
        ];
    }

    protected function connect(string $target)
    {
        return @stream_socket_client($target, $errorCode, $errorMessage, 2, STREAM_CLIENT_CONNECT);
    }
}
