<?php

/**
 * Translate fixed workspace labels. Callers retain the original values for URLs,
 * stored status codes, user-authored descriptions, and organization data.
 */
function workspace_text(string $text): string
{
    $locale = service('language')->getLocale();
    if (! in_array($locale, ['hi', 'bn'], true)) {
        return $text;
    }
    $labels = lang('ModuleInterface.labels');
    return is_array($labels) ? ($labels[$text] ?? $text) : $text;
}
