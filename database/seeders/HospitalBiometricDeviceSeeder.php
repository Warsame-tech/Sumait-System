<?php

namespace Database\Seeders;

use App\Models\BiometricDevice;
use Illuminate\Database\Seeder;

class HospitalBiometricDeviceSeeder extends Seeder
{
    public function run(): void
    {
        // Explicit screenshot import only. Do not fabricate a serial or use PC Device ID as SN.
        // firstOrCreate preserves subsequent administrator edits, including a verified serial.
        BiometricDevice::firstOrCreate(['name' => 'Hospital ZKTeco Attendance Machine'], [
            'brand' => 'ZKTeco', 'model' => null, 'firmware' => null, 'serial_number' => null,
            'protocol' => 'iclock_attlog_v1', 'ip_address' => '192.168.88.110', 'port' => 4370,
            'timezone' => 'Africa/Mogadishu', 'is_active' => false, 'protocol_verified' => false,
            'observed_settings' => [
                'source' => 'User-supplied machine screenshots, 8 November 2026',
                'server_mode' => 'ADMS', 'adms_server_address' => '0.0.0.0', 'adms_server_port' => 8081,
                'enable_domain_name' => false, 'enable_proxy_server' => false,
                'subnet_mask' => '255.255.255.0', 'gateway' => '192.168.88.1', 'dns' => '0.0.0.0',
                'dhcp' => false, 'wifi_enabled' => true, 'pc_device_id' => 8,
                'ethernet_ip_note' => 'Appears to be 192.168.88.110; glare obscures part of the display. Verify on machine.',
                'wifi_note' => 'Wi-Fi enabled; screenshots do not prove association or internet connectivity.',
                'identity_note' => 'Model, firmware and serial not shown. PC Device ID is not the serial number.',
                'transport_note' => 'HTTPS/client-certificate capability unknown; port 8081 does not establish TLS support.',
            ],
        ]);
    }
}
