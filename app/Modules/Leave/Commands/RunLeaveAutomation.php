<?php

namespace App\Modules\Leave\Commands;

use App\Modules\Leave\Services\LeaveAutomation;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DateTimeImmutable;
use DomainException;

final class RunLeaveAutomation extends BaseCommand
{
    protected $group = 'Leave';
    protected $name = 'hrm:leave-run';
    protected $description = 'Posts leave accruals, scheduled year closures, reviewer escalations and rolling comp-off expiries for one organization.';
    protected $usage = 'hrm:leave-run <company-id>';

    public function run(array $params): int
    {
        $id = filter_var($params[0] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (count($params) !== 1 || $id === false) {
            CLI::error('Usage: spark hrm:leave-run <company-id>');
            return EXIT_ERROR;
        }
        try {
            $result = (new LeaveAutomation(db_connect()))->run($id, new DateTimeImmutable());
        } catch (DomainException $error) {
            CLI::error($error->getMessage());
            return EXIT_ERROR;
        }
        CLI::write(sprintf(
            'Accruals posted: %d | Balance years closed: %d | Blocked year closures: %d | Escalated requests: %d | Blocked escalations: %d | Expiry entries: %d',
            $result['accruals'], $result['year_closures'], $result['blocked_year_closures'],
            $result['escalations'], $result['blocked_escalations'], $result['expiries'],
        ));
        return $result['blocked_escalations'] > 0 || $result['blocked_year_closures'] > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
