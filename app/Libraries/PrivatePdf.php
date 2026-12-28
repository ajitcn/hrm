<?php

namespace App\Libraries;

use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Employees\Services\PrivateUploadScanner;
use DomainException;
use finfo;

final class PrivatePdf
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function protect(string $contents): string
    {
        if (strlen($contents) > self::MAX_BYTES || ! str_starts_with($contents, '%PDF-')
            || (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) !== 'application/pdf') {
            throw new DomainException('Choose a PDF up to 2 MB for the evidence.');
        }
        (new PrivateUploadScanner())->verify($contents);
        return (new EmployeeRecordEncryption())->seal($contents);
    }

    public function contents(string $protected): string
    {
        return (new EmployeeRecordEncryption())->open($protected);
    }
}
