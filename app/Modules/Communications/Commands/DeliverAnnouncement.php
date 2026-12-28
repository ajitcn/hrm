<?php

namespace App\Modules\Communications\Commands;

use App\Libraries\RecordQuery;
use App\Modules\Communications\Services\AnnouncementDelivery;
use App\Modules\Communications\Services\AnnouncementTransport;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DomainException;

final class DeliverAnnouncement extends BaseCommand
{
    protected $group = 'Operations';
    protected $name = 'hrm:deliver-announcement';
    protected $description = 'Checks or delivers external notifications for one published announcement.';
    protected $usage = 'hrm:deliver-announcement <company-id> <announcement-id> [--send]';
    protected $options = ['--send' => 'Send after reviewing the dry run and confirming provider activation.'];

    public function run(array $params)
    {
        $company = RecordQuery::positiveId($params[0] ?? null);
        $notice = RecordQuery::positiveId($params[1] ?? null);
        if ($company === null || $notice === null) {
            CLI::error($this->usage);
            return EXIT_ERROR;
        }
        $send = array_key_exists('send', $params) || CLI::getOption('send') !== null;
        try {
            $result = (new AnnouncementDelivery(db_connect()))->forAnnouncement($company, $notice, $send, new AnnouncementTransport());
        } catch (DomainException $error) {
            CLI::error($error->getMessage());
            return EXIT_ERROR;
        }
        CLI::write(sprintf('%s | Eligible: %d | Newly accepted: %d', $send ? 'Send' : 'Dry run', $result['eligible'], $result['accepted']));
        if ($result['needsSetup'] !== []) {
            CLI::write('Requested channels that need provider setup: ' . implode(', ', $result['needsSetup']));
        }
        $attempts = $result['attempts'];
        $unresolved = $attempts['review'] + $attempts['reserved'];
        CLI::write(sprintf('Recorded attempts | Accepted: %d | Needs reconciliation: %d', $attempts['accepted'], $unresolved));
        return $unresolved === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
