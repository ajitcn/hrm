<?php

namespace App\Modules\Employees\Commands;

use App\Modules\Employees\Services\EmployeeDocumentBackfill;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DomainException;
use Throwable;

final class EncryptLegacyEmployeeDocuments extends BaseCommand
{
    protected $group = 'Employees';
    protected $name = 'hrm:encrypt-legacy-pdfs';
    protected $description = 'Inspect or encrypt legacy PDFs for one organization using the configured encryption key.';
    protected $usage = 'hrm:encrypt-legacy-pdfs <company-id> <authorized-user-id> [apply]';

    public function run(array $params): int
    {
        $company = filter_var($params[0] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actor = filter_var($params[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $apply = ($params[2] ?? '') === 'apply';
        if ($company === false || $actor === false || count($params) !== ($apply ? 3 : 2)) {
            CLI::error('Usage: ' . $this->usage);
            return EXIT_ERROR;
        }
        try {
            $result = (new EmployeeDocumentBackfill(db_connect()))->run($company, $actor, $apply);
        } catch (DomainException $error) {
            CLI::error($error->getMessage());
            return EXIT_ERROR;
        } catch (Throwable) {
            CLI::error('The backfill stopped on a database or application error. Completed PDFs are safe to skip on retry.');
            return EXIT_ERROR;
        }
        CLI::write(sprintf('%s | Valid: %d | Converted: %d | Skipped: %d | Invalid: %d | Remaining legacy: %d',
            $apply ? 'Apply' : 'Dry run', $result['valid'], $result['converted'], $result['skipped'], $result['invalid'], $result['remaining']));
        if ($result['invalidSample'] !== []) {
            CLI::error('Invalid PDF IDs (up to 20): ' . implode(', ', $result['invalidSample']));
        }

        return $result['invalid'] > 0 || ($apply && $result['remaining'] > 0) ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
