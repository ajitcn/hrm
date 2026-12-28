<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

final class AttendanceMaps extends BaseConfig
{
    public string $tileUrl = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

    public string $tileAttribution = '© OpenStreetMap contributors';

    public string $geocoderUrl = '';

    public string $googleMapsBrowserKey = '';

    public string $googleMapsId = '';
}
