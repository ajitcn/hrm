<?php

/**
 * The goal of this file is to allow developers a location
 * where they can overwrite core procedural functions and
 * replace them with their own. This file is loaded during
 * the bootstrap process and is called during the framework's
 * execution.
 *
 * This can be looked at as a `master helper` file that is
 * loaded early on, and may also contain additional functions
 * that you'd like to use throughout your entire application
 *
 * @see: https://codeigniter.com/user_guide/extending/common.html
 */

/** Convert an encoded label to plain text before the view escapes it for display. */
function plain_label(string $label): string
{
    return trim(str_replace("\u{00A0}", ' ', html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/** Format a date or timestamp for display without changing its time or timezone. */
function display_date(?string $value): string
{
    $value ??= '';
    if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})((?:[ T]\d{2}:\d{2}.*)?)$/D', $value, $date)
        || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
        return $value;
    }

    return $date[3] . '-' . $date[2] . '-' . $date[1] . ($date[4] === '' ? '' : ' ' . substr($date[4], 1));
}

/** Format a payroll or reporting month while leaving canonical form values in ISO order. */
function display_month(string $value): string
{
    return preg_replace('/^(\d{4})-(0[1-9]|1[0-2])$/D', '$2-$1', $value) ?? $value;
}
