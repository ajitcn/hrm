<?php

namespace App\Modules\Leave\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Models\LeaveRuleModel;
use App\Modules\Leave\Models\LeavePolicyModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveAutomation
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function run(int $companyId, DateTimeImmutable $now): array
    {
        $company = (new OrganizationReadModel($this->db))->activeCompany($companyId)
            ?? throw new DomainException('Choose an active organization.');
        $scope = ['company_id' => $companyId, 'tenant_id' => $company['tenant_id']];
        $result = [
            'accruals' => 0, 'year_closures' => 0, 'blocked_year_closures' => 0,
            'escalations' => 0, 'blocked_escalations' => 0, 'expiries' => 0,
        ];
        $routing = new LeaveRouting($this->db);
        $requests = new LeaveRequestModel($this->db);
        $utc = LeaveRouting::utcStamp($now);
        $after = 0;
        while ($batch = $requests->dueEscalations($scope, $utc, $after)) {
            foreach ($batch as $request) {
                $after = (int) $request['id'];
                $outcome = $routing->escalate($company, $scope, $after, (int) $request['employee_id'], $now);
                $result['escalations'] += (int) ($outcome === 'escalated');
                $result['blocked_escalations'] += (int) ($outcome === 'blocked');
            }
        }
        $ledger = new LeaveLedgerModel($this->db);
        $rolling = new RollingLeaveCredits($this->db);
        // This is only an upper bound for the database scan. Each credit uses its original time zone.
        $latestDate = $now->setTimezone(new DateTimeZone('Pacific/Kiritimati'))->format('Y-m-d');
        $after = 0;
        while ($batch = $ledger->dueCredits($scope, $latestDate, $after)) {
            foreach ($batch as $credit) {
                $after = (int) $credit['id'];
                $result['expiries'] += (int) $rolling->expire($scope, $after, (int) $credit['employee_id'], $now);
            }
        }
        if ((new LeaveRuleModel($this->db))->hasCreditRules($scope) || (new LeavePolicyModel($this->db))->configured($scope)) {
            $employees = new EmployeeModel($this->db);
            $credits = new LeaveCredits($this->db);
            $after = 0;
            while ($batch = $employees->activeIdsAfter($scope, $after)) {
                foreach ($batch as $id) {
                    $after = $id;
                    foreach ($credits->runScheduled($scope, $id, $now) as $counter => $count) {
                        $result[$counter] += $count;
                    }
                }
            }
        }
        return $result;
    }
}
