<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeDocumentModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class EmployeeDocumentBackfill
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function run(int $companyId, int $actorId, bool $apply = false): array
    {
        $org = (new OrganizationReadModel($this->db))->activeCompany($companyId);
        $actor = auth()->getProvider()->findById($actorId);
        if ($org === null || $actor === null || ! $actor->isActivated() || $actor->isBanned()
            || array_diff(['employees', 'employee_documents'], AdminAccess::organizationPermissions($actorId, $org)) !== []) {
            throw new DomainException('Use an active account authorized to manage employee documents in this organization.');
        }
        $scope = ['tenant_id' => (int) $org['tenant_id'], 'company_id' => $companyId];
        $encryption = new EmployeeRecordEncryption();
        if ($apply) {
            // Fail before taking write locks if the configured key cannot encrypt and decrypt.
            $this->encryptChecked($encryption, 'employee document backfill key check');
            foreach ([true, false] as $draft) {
                $sample = (new EmployeeDocumentModel($this->db, onboarding: $draft))->latestEncryptedContents($scope);
                if ($sample !== null && ! str_starts_with($encryption->open($sample), '%PDF-')) {
                    throw new DomainException('An existing encrypted file could not be verified. Check the configured encryption keys.');
                }
            }
        }
        $admin = new Administration($this->db);
        $counts = ['valid' => 0, 'converted' => 0, 'skipped' => 0, 'invalid' => 0, 'remaining' => 0];
        $invalidSample = [];

        // Onboarding first, then linked records, so activation can forward a converted PDF safely.
        foreach (['onboarding', 'employee'] as $owner) {
            $model = new EmployeeDocumentModel($this->db, onboarding: $owner === 'onboarding');
            $after = 0;
            while (($ids = $model->legacyIds($scope, $after)) !== []) {
                foreach ($ids as $id) {
                    $after = $id;
                    $convert = function () use ($model, $scope, $id, $owner, $actorId, $apply, $admin, $encryption): string {
                        $record = $model->legacyDocument($scope, $id, $apply);
                        if ($record === null) {
                            return 'skipped';
                        }
                        $bytes = base64_decode($record['contents'], true);
                        if ($bytes === false || $record['mime'] !== 'application/pdf' || ! str_starts_with($bytes, '%PDF-')) {
                            return 'invalid';
                        }
                        if (! $apply) {
                            return 'valid';
                        }
                        if (! $model->replaceLegacyContents($scope, $id, $this->encryptChecked($encryption, $bytes))) {
                            throw new DomainException('The converted PDF could not be verified in storage. The current change was rolled back.');
                        }
                        $admin->record($actorId, 'employee_document.encrypted', $id, $scope, ['encrypted' => false], [
                            'encrypted' => true, 'owner_type' => $owner, 'owner_id' => (int) $record[$owner . '_id'], 'reason' => 'Legacy storage upgrade',
                        ]);

                        return 'converted';
                    };
                    $result = $apply ? $admin->write($convert) : $convert();
                    $counts[$result]++;
                    if ($result === 'invalid' && count($invalidSample) < 20) {
                        $invalidSample[] = $owner . '/' . $id;
                    }
                }
            }
        }
        foreach ([true, false] as $draft) {
            $counts['remaining'] += (new EmployeeDocumentModel($this->db, onboarding: $draft))->legacyCount($scope);
        }

        return $counts + ['invalidSample' => $invalidSample];
    }

    private function encryptChecked(EmployeeRecordEncryption $encryption, string $bytes): string
    {
        $ciphertext = $encryption->seal($bytes);
        if (! hash_equals($bytes, $encryption->open($ciphertext))) {
            throw new DomainException('Encryption round-trip failed. Check the configured key before retrying.');
        }

        return $ciphertext;
    }
}
