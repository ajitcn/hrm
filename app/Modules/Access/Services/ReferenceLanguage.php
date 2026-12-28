<?php

namespace App\Modules\Access\Services;

final class ReferenceLanguage
{
    public const OPTIONS = ['en' => 'English', 'hi' => 'Hindi', 'bn' => 'Bengali'];
    // Retain reference selections saved by earlier versions of the workspace.
    public const SESSION_KEY = 'workspace_language';

    public static function forAccountMenu(): array
    {
        $saved = session()->get(self::SESSION_KEY);
        $code = is_string($saved) && isset(self::OPTIONS[$saved]) ? $saved : 'en';

        return ['code' => $code, 'label' => self::OPTIONS[$code], 'options' => self::OPTIONS];
    }
}
