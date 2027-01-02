<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;
use ZipArchive;

final class PublishedPayslips
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function archive(array $scope, int $id, int $actor): string
    {
        $runs = new PayrollFinalRunModel($this->db);
        $run = $runs->ready() ? $runs->record($scope, $id) : null;
        if (! $run || $run['state'] !== 'locked' || $run['published_at'] === null || ! class_exists(ZipArchive::class)) {
            throw new DomainException('Published payslips unavailable.');
        }
        $snapshot = (new PayrollRunSnapshot($this->db))->read($run);
        $members = new PayrollFinalEmployeeModel($this->db);
        $presenter = new PayrollPayslipPresenter();
        $path = tempnam(WRITEPATH, 'slips-');
        if (! $path) {
            throw new DomainException('Private download storage unavailable.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new DomainException('Cannot create payslip archive.');
            }
            foreach ($snapshot['people'] as $employee => $person) {
                if (! $members->contains($scope, $id, (int) $employee)) {
                    throw new DomainException('The published run has inconsistent membership.');
                }
                $slip = $presenter->fromRun($run, $snapshot, (int) $employee);
                $html = view('App\Modules\Payroll\Views\generated_payslip', compact('slip'), ['saveData' => false]);
                if (! $zip->addFromString('payslip-' . (int) $employee . '.html', $html)) {
                    throw new DomainException('Cannot package payslips.');
                }
            }
            if (! $zip->close() || ! ($bytes = file_get_contents($path))) {
                throw new DomainException('Cannot read the payslip archive.');
            }
            (new Administration($this->db))->record($actor, 'payroll_run.payslips_downloaded', $id, $scope, null,
                ['count' => count($snapshot['people']), 'month' => $run['month_start']]);
            return $bytes;
        } finally {
            unset($zip);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
