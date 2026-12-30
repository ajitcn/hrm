<?php

namespace App\Modules\Communications\Services;

use CodeIgniter\Email\Email;
use Throwable;

final class PrivateSmtpEmail extends Email
{
    // Framework SMTP failure diagnostics can include the entire invitation body.
    protected function spoolEmail(): bool
    {
        try {
            $this->unwrapSpecials();
            return $this->sendWithSmtp();
        } catch (Throwable) {
            return false;
        }
    }
}
