<?php

namespace App\Modules\Expenses\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Expenses\Models\ExpenseClaimModel;
use App\Modules\Expenses\Models\ExpenseEventModel;
use App\Modules\Expenses\Models\ExpenseItemModel;
use App\Modules\Expenses\Services\ExpenseClaims;
use App\Modules\Expenses\Services\ExpensePresenter;
use App\Modules\Expenses\Services\ExpenseReceipt;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DomainException;

final class ExpenseClaimsController extends OrganizationRecordController
{
    public function index(?int $company = null)
    {
        try {
            [$scope, $owner, $org, $permissions, $path, $allowedBranches] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $presenter = new ExpensePresenter();
        $filters = $presenter->filters($this->request->getGet(), $owner === null);
        $page = $this->directoryPage();
        $branches = $owner === null ? (new OrganizationReadModel())->branches($scope, $allowedBranches) : [];
        if ($filters['branch'] !== '' && ! in_array((int) $filters['branch'], array_map('intval', array_column($branches, 'id')), true)) {
            return $this->denied();
        }
        $invalidRange = $filters['spent_from'] !== '' && $filters['spent_to'] !== '' && $filters['spent_from'] > $filters['spent_to'];
        [$records, $counts] = $invalidRange ? [[], []] : (new ExpenseClaimModel())->directory($scope, $owner, $filters, $page, $allowedBranches);
        $data = $presenter->directory($path, $records, $counts, $filters, $page, $branches, $owner === null)
            + compact('org', 'permissions', 'path', 'invalidRange') + [
            'duties' => $owner === null ? [] : (new FieldDutyModel())->expenseOptions($scope),
            'requestKey' => bin2hex(random_bytes(16)),
            'primaryRecordAction' => $owner === null ? null : ['label' => 'New claim', 'href' => '#expense-new', 'editor' => true, 'icon' => 'plus'],
        ];
        return $this->show('directory', $owner === null ? 'Expense claims' : 'My expenses', $data);
    }

    public function teamDetail(int $company, int $id)
    {
        return $this->detail($id, $company);
    }

    public function detail(int $id, ?int $company = null)
    {
        try {
            [$scope, $owner, $org, $permissions, $back, $allowedBranches] = $this->access($company);
            $claim = (new ExpenseClaimModel())->record($scope, $id, $owner, $allowedBranches)
                ?? throw new DomainException('Claim access denied.');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "$back/$id";
        $actions = (new ExpenseClaims(db_connect()))->actions($claim, (int) auth()->id(), $owner, $permissions);
        $data = (new ExpensePresenter())->detail(
            $claim, (new ExpenseItemModel())->lines($claim), (new ExpenseEventModel())->history($claim), $path, $actions,
            $owner !== null || ModuleActionAccess::allows($permissions, 'expense_claims', 'receipt'),
        );
        $suffix = $this->directoryQuery($owner === null);
        $backUrl = site_url($back) . $suffix;
        $path .= $suffix;
        return $this->show('detail', $claim['title'], $data + compact('org', 'permissions', 'claim', 'path', 'backUrl'));
    }

    public function create()
    {
        try {
            [$employee] = $this->access(null);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->recordWrite('my-expenses', function () use ($employee): string {
            $claim = (new ExpenseClaims(db_connect()))->create($employee, (int) auth()->id(), $this->request->getPost());
            return "my-expenses/$claim";
        }, 'Expense draft created. Add items before submitting.');
    }

    public function teamChange(int $company, int $id)
    {
        return $this->change($id, $company);
    }

    public function change(int $id, ?int $company = null)
    {
        try {
            [$scope, $owner, , $permissions, $path, $allowedBranches] = $this->access($company);
            if ($company !== null) {
                $action = match ($this->input('action')) {
                    'approve', 'return', 'decline' => 'review',
                    'pay', 'payroll' => 'settle',
                    default => throw new DomainException('Choose a valid team expense action.'),
                };
                [, , , $actionBranches] = $action === 'review'
                    ? $this->authorizeAction($company, 'expense_claims', 'review')
                    : $this->authorize($company, 'expense_settle');
                $allowedBranches = AdminAccess::intersectBranches($allowedBranches, $actionBranches);
            }
            $claim = (new ExpenseClaimModel())->record($scope, $id, $owner, $allowedBranches)
                ?? throw new DomainException('Claim access denied.');
        } catch (DomainException) {
            return $this->denied();
        }
        $returnPath = "$path/$id" . $this->directoryQuery($owner === null);
        return $this->recordWrite($returnPath, function () use ($claim, $owner, $permissions, $allowedBranches): void {
            $form = $this->request->getPost();
            $receipt = ($form['action'] ?? null) === 'add_item' && $owner !== null ? $this->uploadedReceipt() : null;
            (new ExpenseClaims(db_connect()))->change($claim, (int) auth()->id(), $owner, $permissions, $form, $receipt, $allowedBranches);
        }, 'Expense claim updated.');
    }

    private function directoryPage(): int
    {
        return min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
    }

    private function directoryQuery(bool $team): string
    {
        $presenter = new ExpensePresenter();
        return $presenter->query($presenter->filters($this->request->getGet(), $team), $this->directoryPage());
    }

    public function teamReceipt(int $company, int $id, int $item)
    {
        return $this->receipt($id, $item, $company);
    }

    public function receipt(int $id, int $item, ?int $company = null)
    {
        try {
            [$scope, $owner, , , , $allowedBranches] = $this->access($company, 'receipt');
            $claim = (new ExpenseClaimModel())->record($scope, $id, $owner, $allowedBranches) ?? throw new DomainException();
            $line = (new ExpenseItemModel())->item($claim, $item);
            if ($line === null || $line['receipt'] === null) {
                throw new DomainException();
            }
            $file = (new ExpenseReceipt())->download($line);
        } catch (DomainException) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'private, no-store')->setBody('Receipt unavailable.');
        }
        return $this->response->download($file['name'], $file['contents'], true)
            ->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
    }

    private function uploadedReceipt(): ?string
    {
        $file = $this->request->getFile('receipt');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (! $file->isValid() || $file->getSize() > ExpenseReceipt::MAX_BYTES) {
            throw new DomainException('Select a valid PDF, JPEG, or PNG receipt up to 2 MB.');
        }
        $contents = file_get_contents($file->getTempName());
        if ($contents === false) {
            throw new DomainException('The uploaded receipt could not be read.');
        }
        return $contents;
    }

    private function access(?int $company, string $action = 'view'): array
    {
        if ($company !== null) {
            [$org, $scope, $permissions, $branches] = $this->authorizeAction($company, 'expense_claims', $action);
            return [$scope, null, $org, $permissions, "organization/$company/expenses", $branches];
        }
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id()) ?? throw new DomainException('Employee access denied.');
        return [$employee, (int) $employee['id'], null, [], 'my-expenses', null];
    }

    private function show(string $view, string $title, array $data)
    {
        $feature = 'App\Modules\Expenses\Views\\' . $view;
        if ($data['org'] === null) {
            return $this->selfRecordPage('components/self_record_page', [
                'feature' => $feature, 'title' => $title, 'featureData' => $data, 'primaryRecordAction' => $data['primaryRecordAction'],
            ]);
        }
        return $this->page($data + ['section' => 'expenses', 'pageTitle' => $title, 'featureView' => $feature]);
    }
}
