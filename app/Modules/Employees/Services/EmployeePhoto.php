<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Employees\Models\EmployeeSensitiveRecordModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class EmployeePhoto
{
    public const DEFAULT_IMAGE = 'images/employee-placeholder.png';
    public const MAX_BYTES = 1024 * 1024;

    public function __construct(private BaseConnection $db)
    {
    }

    public function visible(array $employee, bool $draft): bool
    {
        return ((new EmployeeSensitiveRecordModel($this->db))->findForOwner($employee, $draft, 'photo')['ciphertext'] ?? '') !== '';
    }

    public function contents(array $employee, bool $draft): ?string
    {
        $row = (new EmployeeSensitiveRecordModel($this->db))->findForOwner($employee, $draft, 'photo');
        return ($row['ciphertext'] ?? '') === '' ? null : (new EmployeeRecordEncryption())->open($row['ciphertext']);
    }

    public function save(array $employee, bool $draft, int $actor, ?string $upload, bool $selfService = false): void
    {
        $photo = $upload === null ? '' : (new EmployeeRecordEncryption())->seal($this->jpeg($upload));
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $draft, $actor, $photo, $admin, $selfService): void {
            if ($draft) {
                (new EmployeeOnboardingModel($this->db))->lockPending($employee, (int) $employee['id']);
            } else {
                $employees = new EmployeeModel($this->db);
                $employees->lockForChange($employee, (int) $employee['id']);
                // A concurrent exit or account change can revoke access while an upload is being processed.
                if ($selfService && (int) ($employees->activeForAccount($actor)['id'] ?? 0) !== (int) $employee['id']) {
                    throw new DomainException('An active employee profile is required to update your photo.');
                }
            }
            $model = new EmployeeSensitiveRecordModel($this->db);
            $row = $model->findForOwner($employee, $draft, 'photo', true);
            if ($photo === '' && ($row['ciphertext'] ?? '') === '') {
                return;
            }
            $model->saveForOwner($employee, $draft, 'photo', [
                'ciphertext' => $photo, 'revision' => (int) ($row['revision'] ?? 0) + 1,
            ], $row !== null);
            $admin->record($actor, 'employee_photo.updated', (int) $employee['id'], $employee,
                ['present' => ($row['ciphertext'] ?? '') !== ''], ['present' => $photo !== '', 'onboarding' => $draft]);
        });
    }

    private function jpeg(string $contents): string
    {
        if (! extension_loaded('gd') || strlen($contents) > self::MAX_BYTES) {
            throw new DomainException('Image support requires PHP GD. Choose a JPEG or PNG up to 1 MB.');
        }
        $size = @getimagesizefromstring($contents);
        if ($size === false || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
            || min($size[0], $size[1]) < 1 || max($size[0], $size[1]) > 2400) {
            throw new DomainException('Choose a JPEG or PNG with dimensions up to 2400 × 2400 pixels.');
        }
        (new PrivateUploadScanner())->verify($contents);
        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            throw new DomainException('The image could not be opened.');
        }
        $width = max(1, (int) round($size[0] * 256 / max($size[0], $size[1])));
        $height = max(1, (int) round($size[1] * 256 / max($size[0], $size[1])));
        $target = imagecreatetruecolor($width, $height);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);

        // Encoding the decoded pixels removes arbitrary metadata and the original upload.
        ob_start();
        try {
            $success = imagejpeg($target, null, 80);
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $success || ! is_string($jpeg) || strlen($jpeg) > 45_000) {
            throw new DomainException('The employee photo could not be saved.');
        }
        return $jpeg;
    }
}
