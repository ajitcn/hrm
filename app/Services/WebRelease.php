<?php

declare(strict_types=1);

namespace App\Services;

final class WebRelease
{
    private static function release(): array
    {
        static $release;
        return $release ??= json_decode(file_get_contents(FCPATH . 'hrm-release.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function version(): string
    {
        return self::release()['version'];
    }

    public static function url(string $asset): string
    {
        return base_url($asset) . '?v=' . self::version();
    }

    // Relative imports in both eager and lazy modules must resolve to the same build.
    public static function importMap(): string
    {
        $imports = [];
        foreach (self::release()['modules'] as $module) {
            $imports[base_url($module)] = self::url($module);
        }
        return json_encode(compact('imports'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
