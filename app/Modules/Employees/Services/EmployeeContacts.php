<?php

declare(strict_types=1);

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeContactModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

/** Build once under the company write lock, including for a whole import. */
final class EmployeeContacts
{
    private array $emails = [];
    private array $phones = [];
    private string $country;

    public function __construct(BaseConnection $db, array $scope, ?int $employeeId = null, ?int $draftId = null)
    {
        $company = (new OrganizationReadModel($db))->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $this->country = $company['country'] ?? throw new DomainException('Select an active organization.');
        foreach ((new EmployeeContactModel($db))->contacts($scope, $employeeId, $draftId) as [$email, $legacy, $phone]) {
            $this->emails[strtolower(trim($email))] = true;
            $this->emails[strtolower(trim($legacy))] = true;
            $this->phones[$this->mobileKey($phone)] = true;
        }
    }

    public static function phone(array $record): string
    {
        return json_decode($record['onboarding_profile'] ?? '', true)['phone'] ?? '';
    }

    public function reserve(string $email, string $phone = ''): void
    {
        $email = strtolower(trim($email));
        $number = $this->mobileKey($phone);
        if ($email !== '' && isset($this->emails[$email])) {
            throw new DomainException('This email is already used by another employee in this organization.');
        }
        if (trim($phone) !== '' && $number === '') {
            throw new DomainException('Enter a valid mobile number.');
        }
        if ($number !== '' && isset($this->phones[$number])) {
            throw new DomainException('This mobile number is already used by another employee in this organization.');
        }
        $this->emails[$email] = true;
        $this->phones[$number] = true;
    }

    private function mobileKey(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }
        if (! str_starts_with(trim($phone), '+') && preg_match('/^0?([1-9]\d{9})$/D', $digits, $parts)) {
            return match ($this->country) {
                'IN' => '91' . $parts[1],
                'BD' => '880' . $parts[1],
                default => $digits,
            };
        }
        return $digits;
    }
}
