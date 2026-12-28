<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Payroll\Services\LoanCorrections;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class LoanCorrectionController extends PayrollOrganizationController
{
    public function save(int $company, int $loan)
    {
        try {
            [, $scope] = $this->payrollAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }

        $location = site_url("organization/$company/payroll/loans/$loan");
        $actor = (int) auth()->id();
        $input = $this->request->getPost();
        $workflow = new LoanCorrections(db_connect());
        try {
            if (isset($input['decision'])) {
                $workflow->decide($scope, $loan, $actor, $input);
            } else {
                $workflow->submit($scope, $loan, $actor, $input);
            }
            return redirect()->to($location)->with('admin_notice', 'Loan correction updated.');
        } catch (DomainException $error) {
            return redirect()->to($location)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->payrollWriteError($location, $error);
        }
    }
}
