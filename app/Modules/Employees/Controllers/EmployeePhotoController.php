<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeePhoto;
use DomainException;

final class EmployeePhotoController extends EmployeeRecordController
{
    public function index(int $companyId, int $employeeId, string $type = 'employee')
    {
        $draft = $type === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, onboarding: $draft);
        } catch (DomainException) {
            return $this->denied();
        }
        $url = $this->path($companyId, $employeeId, $draft);
        $summary = $this->sectionSummary($data, 'photo', draft: $draft);
        $hasPhoto = $summary['employeeSection']['hasPhoto'];
        $photoActions = [
            ['label' => $hasPhoto ? 'Replace photo' : 'Upload photo', 'href' => '#photo-form', 'icon' => 'edit', 'editor' => true],
        ];
        if ($hasPhoto) {
            $photoActions[] = ['label' => 'Remove photo', 'href' => '#remove-employee-photo', 'icon' => 'archive', 'editor' => true];
        } else {
            $data['primaryRecordAction'] = $photoActions[0];
            $photoActions = [];
        }
        return $this->employeePage($data + $summary + compact('url', 'hasPhoto', 'photoActions'), 'photo');
    }

    public function save(int $companyId, int $employeeId, string $type = 'employee')
    {
        $draft = $type === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, onboarding: $draft);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange($this->path($companyId, $employeeId, $draft), function () use ($data, $draft): void {
            $contents = $this->input('action') === 'remove' ? null : $this->uploadedPhoto();
            (new EmployeePhoto(db_connect()))->save($data['employee'], $draft, (int) auth()->id(), $contents);
        }, 'Employee photo updated.');
    }

    public function image(int $companyId, int $employeeId, string $type = 'employee')
    {
        try {
            $draft = $type === 'onboarding';
            return $this->imageFor($this->record($companyId, $employeeId, AdminAccess::EMPLOYEE_VIEW, onboarding: $draft)['employee'], $draft);
        } catch (DomainException) {
            return $this->denied();
        }
    }

    public function mine()
    {
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id());
        return $employee === null ? $this->denied() : $this->imageFor($employee, false);
    }

    public function saveMine()
    {
        $actor = (int) auth()->id();
        $employee = (new EmployeeModel())->activeForAccount($actor);
        if ($employee === null) {
            return $this->denied();
        }

        return $this->employeeChange('my-profile', function () use ($employee, $actor): void {
            (new EmployeePhoto(db_connect()))->save($employee, false, $actor, $this->uploadedPhoto(), selfService: true);
        }, 'Profile photo updated.');
    }

    private function uploadedPhoto(): string
    {
        $file = $this->request->getFile('photo');
        if ($file === null || ! $file->isValid() || $file->getSize() > EmployeePhoto::MAX_BYTES) {
            throw new DomainException('Choose a JPEG or PNG up to 1 MB.');
        }

        return file_get_contents($file->getTempName()) ?: '';
    }

    private function imageFor(array $employee, bool $draft)
    {
        $this->response->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
        try {
            $image = (new EmployeePhoto(db_connect()))->contents($employee, $draft);
        } catch (DomainException) {
            return $this->response->setStatusCode(503);
        }
        return $image === null ? $this->response->setStatusCode(404)
            : $this->response->setContentType('image/jpeg')->setBody($image);
    }

    private function path(int $companyId, int $id, bool $draft): string
    {
        return "organization/$companyId/employees/" . ($draft ? "onboarding/$id" : $id) . '/photo';
    }
}
