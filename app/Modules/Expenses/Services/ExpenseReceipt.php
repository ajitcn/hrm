<?php

namespace App\Modules\Expenses\Services;

use App\Libraries\PrivatePdf;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Employees\Services\PrivateUploadScanner;
use DomainException;
use finfo;

final class ExpenseReceipt
{
    public const MAX_BYTES = PrivatePdf::MAX_BYTES;
    private const EXTENSIONS = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function protect(string $contents): array
    {
        $mime = strlen($contents) <= self::MAX_BYTES ? (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) : null;
        if (! isset(self::EXTENSIONS[$mime])) {
            throw new DomainException('Choose a PDF, JPEG, or PNG receipt up to 2 MB.');
        }
        if ($mime === 'application/pdf') {
            return ['receipt' => (new PrivatePdf())->protect($contents), 'receipt_type' => $mime];
        }
        $image = @getimagesizefromstring($contents);
        if ($image === false || $image['mime'] !== $mime || $image[0] < 1 || $image[1] < 1
            || $image[0] * $image[1] > 40_000_000) {
            throw new DomainException('Choose a valid receipt photo.');
        }
        (new PrivateUploadScanner())->verify($contents);
        return ['receipt' => (new EmployeeRecordEncryption())->seal($contents), 'receipt_type' => $mime];
    }

    public function download(array $item): array
    {
        $mime = $item['receipt_type'] ?? null;
        if (! isset(self::EXTENSIONS[$mime]) || ! is_string($item['receipt'] ?? null)) {
            throw new DomainException('Receipt unavailable.');
        }
        return ['name' => 'expense-receipt.' . self::EXTENSIONS[$mime], 'contents' => (new EmployeeRecordEncryption())->open($item['receipt'])];
    }
}
