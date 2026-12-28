<?php

namespace App\Modules\Communications\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class AnnouncementDeliveryModel extends OrganizationScopedModel
{
    protected $table = 'hr_announcement_delivery_preferences';

    public function current(array $scope, int $employee): ?array
    {
        return $this->inOrganization($scope)->where('employee_id', $employee)->get()->getRowArray();
    }

    public function savePreferences(array $scope, int $employee, array $preferences): void
    {
        if ($this->current($scope, $employee) === null) {
            $this->db->table($this->table)->insert($scope + ['employee_id' => $employee] + $preferences);
            return;
        }
        $this->inOrganization($scope)->where('employee_id', $employee)->update($preferences);
    }

    public function batch(array $scope, int $after): array
    {
        return $this->inOrganization($scope)->where('employee_id >', $after)
            ->groupStart()->where('email_digest !=', null)->orWhere('sms', 1)->orWhere('whatsapp', 1)->groupEnd()
            ->orderBy('employee_id')->get(100)->getResultArray();
    }

    public function attempted(array $key): bool
    {
        return $this->attempt($key)->countAllResults() !== 0;
    }

    public function reserve(array $key, int $account, string $time): void
    {
        $this->db->table('hr_announcement_deliveries')->insert($key + [
            'user_id' => $account, 'state' => 'reserved', 'reserved_at' => $time,
        ]);
    }

    public function finish(array $key, bool $accepted, string $time): void
    {
        $this->attempt($key)->where('state', 'reserved')->update([
            'state' => $accepted ? 'accepted' : 'review', 'completed_at' => $time,
        ]);
    }

    public function counts(array $scope, int $notice): array
    {
        $rows = $this->db->table('hr_announcement_deliveries')->select('state')->selectCount('state', 'total')
            ->where(['tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'announcement_id' => $notice])
            ->groupBy('state')->get()->getResultArray();
        return array_map('intval', array_column($rows, 'total', 'state')) + ['accepted' => 0, 'review' => 0, 'reserved' => 0];
    }

    private function attempt(array $key): BaseBuilder
    {
        return $this->db->table('hr_announcement_deliveries')->where($key);
    }
}
