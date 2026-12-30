<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use DomainException;

final class PayrollSubmission
{
    public static function allowed(array $scope, int $actor, array $permissions, string $review): bool
    {
        return in_array($review, $permissions, true) && AdminAccess::hasCompanyHrAuthority($actor, $scope);
    }

    /** A missing choice preserves the previous form's behavior, including programmatic submissions. */
    public static function choice(array $input, bool $allowed, bool $draft = false): array
    {
        $state = $input['submission_state'] ?? ($draft ? 'draft' : 'review');
        if ($state === 'review' || ($draft && $state === 'draft')) {
            return ['state' => $state, 'reason' => ''];
        }
        if ($state !== 'approved' || ! $allowed) {
            throw new DomainException('Choose an available submission status.');
        }
        $reason = $input['approval_reason'] ?? '';
        if (! is_string($reason) || trim($reason) === '' || mb_strlen(trim($reason)) > 250) {
            throw new DomainException('Enter an approval reason of up to 250 characters.');
        }
        return ['state' => $state, 'reason' => trim($reason)];
    }
}
