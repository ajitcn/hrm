<?php

namespace App\Modules\Cases\Controllers;

use App\Libraries\PrivatePdf;
use App\Modules\Cases\Services\CaseUnavailable;
use App\Modules\Cases\Services\CaseWorkflow;
use DomainException;

final class CaseEvidenceController extends CaseController
{
    public function uploadMine(int $id)
    {
        return $this->caseWrite("my-cases/$id", fn () => $this->upload($this->employeeContext(), $id, 'employee'), 'Evidence added.');
    }

    public function downloadMine(int $id, int $file)
    {
        try {
            $employee = $this->employeeContext();
        } catch (CaseUnavailable) {
            return $this->missing();
        }
        return $this->download($employee, $id, $file, 'employee');
    }

    public function uploadForReview(int $companyId, int $id)
    {
        try {
            $workspace = $this->staffContext($companyId, 'case_review');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->caseWrite("organization/$companyId/cases/$id", fn () => $this->upload($workspace['scope'], $id, 'review'), 'Evidence added.');
    }

    public function downloadForReview(int $companyId, int $id, int $file)
    {
        try {
            $workspace = $this->staffContext($companyId, 'case_review');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->download($workspace['scope'], $id, $file, 'review');
    }

    private function upload(array $scope, int $id, string $audience): void
    {
        $upload = $this->request->getFile('evidence');
        if ($upload === null || ! $upload->isValid() || $upload->getSize() > PrivatePdf::MAX_BYTES) {
            throw new DomainException('Choose a PDF up to 2 MB for the evidence.');
        }
        $bytes = file_get_contents($upload->getTempName(), length: PrivatePdf::MAX_BYTES + 1);
        if ($bytes === false) {
            throw new DomainException('The uploaded evidence could not be read.');
        }
        (new CaseWorkflow(db_connect()))->attach($scope, $id, (int) auth()->id(), $audience, $this->number('revision') ?? 0, $bytes);
    }

    private function download(array $scope, int $id, int $file, string $audience)
    {
        try {
            $pdf = (new CaseWorkflow(db_connect()))->download($scope, $id, (int) auth()->id(), $audience, $file);
        } catch (CaseUnavailable) {
            return $this->missing();
        } catch (DomainException) {
            return $this->temporarilyUnavailable();
        }
        return $this->response->download("case-evidence-$file.pdf", $pdf)->noCache()
            ->setContentType('application/pdf')->setHeader('X-Content-Type-Options', 'nosniff');
    }
}
