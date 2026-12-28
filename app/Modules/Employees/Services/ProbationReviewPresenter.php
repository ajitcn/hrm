<?php

namespace App\Modules\Employees\Services;

use DateTimeImmutable;

final class ProbationReviewPresenter
{
    public static function editor(array $employee, array $state, DateTimeImmutable $today, int $actor, string $url, array $returnFields = []): ?array
    {
        $date = $today->format('Y-m-d');
        if (! $employee['active'] || (int) $employee['user_id'] === $actor
            || $state['start'] === '' || $state['start'] > $date || $state['confirmedOn'] !== '') {
            return null;
        }

        $suffix = $returnFields === [] ? '' : '-' . $employee['id'];
        $confirmId = 'confirm-probation' . $suffix;
        $extendId = 'extend-probation' . $suffix;
        $firstExtensionDate = (new DateTimeImmutable(max($date, $state['deadline']), $today->getTimezone()))
            ->modify('+1 day')->format('Y-m-d');
        $actions = [
            ['label' => 'Confirm probation', 'href' => '#' . $confirmId, 'editor' => true, 'icon' => 'audit'],
            ['label' => 'Extend probation', 'href' => '#' . $extendId, 'editor' => true, 'icon' => 'calendar'],
        ];

        return [
            'employeeName' => $employee['name'], 'url' => $url,
            'fields' => ['version' => ProbationReview::version($employee, $state)] + $returnFields,
            'firstExtensionDate' => $firstExtensionDate, 'actions' => $actions,
        ] + compact('confirmId', 'extendId');
    }
}
