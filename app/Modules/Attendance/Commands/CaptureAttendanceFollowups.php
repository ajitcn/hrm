<?php

namespace App\Modules\Attendance\Commands;

use App\Modules\Attendance\Services\AttendanceFollowups;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DateTimeImmutable;
use DomainException;

final class CaptureAttendanceFollowups extends BaseCommand
{
    protected $group = 'Attendance';
    protected $name = 'hrm:attendance-followups';
    protected $description = 'Captures the daily branch attendance follow-up counts after 11:00 local time.';
    protected $usage = 'hrm:attendance-followups <company-id>';

    public function run(array $params): int
    {
        $company = filter_var($params[0] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (count($params) !== 1 || $company === false) {
            CLI::error('Usage: spark hrm:attendance-followups <company-id>');
            return EXIT_ERROR;
        }
        try {
            $count = (new AttendanceFollowups(db_connect()))->capture($company, new DateTimeImmutable());
        } catch (DomainException $error) {
            CLI::error($error->getMessage());
            return EXIT_ERROR;
        }
        CLI::write(sprintf('Branch attendance summaries captured: %d', $count));
        return EXIT_SUCCESS;
    }
}
