<?php

namespace App\Modules\Cases\Services;

use DomainException;

final class CaseUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('This case or evidence is unavailable.');
    }
}
