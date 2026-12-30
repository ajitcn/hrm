<?php

namespace App\Modules\Performance\Services;

use App\Libraries\RecordQuery;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\EmployeePayrollProfiles;
use App\Modules\Performance\Models\PerformanceReviewModel;
use DateTimeImmutable;

final class PerformancePresenter
{
    public function directory(
        string $path, int $company, int $year, int $current, array $filters, int $page, int $total,
        array $reviews, int $actor, bool $canSubmit, bool $canApprove,
    ): array
    {
        $rows = [];
        foreach ($reviews as $review) {
            $employeeUrl = site_url("organization/$company/employees/{$review['employee_id']}/performance");
            $actions = [['label' => 'Open reviews', 'href' => $employeeUrl, 'icon' => 'audit', 'quiet' => true, 'compact' => true]];
            if ($canSubmit && $review['employee_active'] && (int) $review['employee_account'] !== $actor
                && PerformanceRating::canEditPending($review, $actor)) {
                $actions[] = ['label' => 'Edit rating', 'href' => $employeeUrl . '#performance-revise-' . $review['id'], 'icon' => 'edit'];
            }
            if ($canApprove && $review['state'] === 'pending' && $review['employee_active']
                && (int) $review['employee_account'] !== $actor && PerformanceRating::canDecidePending($review, $actor)) {
                $actions[] = ['label' => 'Review increment', 'href' => $employeeUrl . '#performance-decision-' . $review['id'], 'icon' => 'audit'];
            }
            $rows[] = [
                'name' => $review['employee'],
                'subtitle' => implode(' · ', array_filter(
                    [$review['employee_number'], $review['branch']],
                    static fn (?string $value): bool => $value !== null && $value !== '',
                )),
                'cells' => [
                    self::scoreBadge($review),
                    [
                        'status' => self::badge($review['state']),
                        'reviewer' => $review['state'] === 'pending' ? $review['reviewer_label'] : null,
                    ],
                ],
                'actions' => $actions,
            ];
        }
        $years = array_reverse(range(2000, $current));
        return [
            'collection' => [
                'key' => 'performance-directory', 'heading' => "Annual reviews · $year", 'nameColumn' => 'Employee',
                'columns' => ['Score', 'Review status'],
                'cellViews' => [1 => 'App\Modules\Performance\Views\review_status'],
                'rows' => $rows, 'responsiveRows' => true,
                'meta' => RecordQuery::countLabel(count($rows), $total, 'review', 'reviews'),
                'empty' => 'No performance reviews match these filters.',
            ],
            'search' => $filters + [
                'path' => $path, 'label' => 'Employee name or branch', 'statuses' => array_values(PerformanceRating::STATES),
                'activeCount' => count(array_filter($filters, static fn (string $value): bool => $value !== '')) + (int) ($year !== $current),
                'textFilters' => ['employee_number' => [
                    'label' => 'Employee number', 'value' => $filters['employee_number'], 'maxLength' => 40,
                ]],
                'resetUrl' => site_url($path), 'selects' => ['year' => [
                    'label' => 'Review year', 'placeholder' => (string) $current, 'value' => (string) $year,
                    'options' => array_combine($years, $years),
                ]],
            ],
            'pager' => ['page' => $page, 'more' => $page * PerformanceReviewModel::PAGE_SIZE < $total,
                'filters' => ['year' => $year] + array_filter($filters, static fn (string $value): bool => $value !== '')],
        ];
    }

    public function employee(
        string $path, array $reviews, array $salary, array $profiles, int $actor, bool $canSeePay, bool $canRate, bool $canDecide,
        DateTimeImmutable $today, string $currency,
    ): array {
        $rows = [];
        $details = [];
        $year = (int) $today->format('Y');
        $minMonth = $today->format('Y-m');
        $newMonth = $today->modify('first day of next month')->format('Y-m');
        $editors = $canRate ? [$this->ratingForm('performance-new', $year, $newMonth, $minMonth)] : [];
        $seen = [];
        foreach ($reviews as $review) {
            $id = (int) $review['id'];
            $reviewYear = (int) $review['review_year'];
            $scores = json_decode($review['scores'], true, flags: JSON_THROW_ON_ERROR);
            $scoresByLabel = [];
            $breakdown = [];
            foreach (PerformanceRating::CRITERIA as $key => $label) {
                $scoresByLabel[$label] = $scores[$key] . ' / 10';
                $breakdown[] = [
                    'label' => $key === 'communication' ? 'Communication' : $label,
                    'description' => $label,
                    'marks' => (int) $scores[$key],
                ];
            }
            $canReview = $canDecide && PerformanceRating::canDecidePending($review, $actor);
            $actions = [['label' => 'View rating', 'href' => "#performance-review-$id", 'editor' => true, 'quiet' => true, 'icon' => 'file']];
            if ($canReview) {
                $actions[] = ['label' => 'Review increment', 'href' => "#performance-decision-$id", 'editor' => true, 'icon' => 'audit'];
            }
            if ($canRate && ! isset($seen[$reviewYear])
                && ($review['state'] === 'returned' || PerformanceRating::canEditPending($review, $actor))) {
                $key = "performance-revise-$id";
                $actions[] = ['label' => $review['state'] === 'pending' ? 'Edit rating' : 'Revise rating',
                    'href' => '#' . $key, 'editor' => true, 'icon' => 'edit'];
                $editors[] = $this->ratingForm($key, $reviewYear, max(substr($review['effective_month'], 0, 7), $minMonth), $minMonth, $review, $scores, $canSeePay);
            }
            $seen[$reviewYear] = true;
            $rejected = $review['state'] === 'rejected';
            $bps = (int) ($review['final_bps'] ?? $review['proposed_bps']);
            $month = substr($review['effective_month'], 5, 2) . '-' . substr($review['effective_month'], 0, 4);
            $pay = $canSeePay ? [
                'Effective month' => $month, 'Proposed increment' => PerformanceRating::decimal((int) $review['proposed_bps']) . '%',
                ...($review['final_bps'] === null ? [] : ['Approved increment' => PerformanceRating::decimal($bps) . '%']),
                'Base monthly pay' => $this->money($review['base_minor'], $review['currency']),
                ($rejected ? 'Proposed monthly increase' : 'Monthly increase') => $this->money($review['increment_minor'], $review['currency']),
                ($rejected ? 'Proposed revised monthly pay' : 'Revised monthly pay') => $this->money($review['revised_minor'], $review['currency']),
            ] : [];
            $payCells = [];
            if ($canSeePay) {
                $payCells = $rejected ? [null, null] : [
                    ['value' => PerformanceRating::decimal($bps) . '%', 'caption' => 'From ' . $month],
                    ['value' => $pay['Revised monthly pay'], 'caption' => $review['state'] === 'approved' ? 'Approved' : 'Proposed'],
                ];
            }
            $scoreBadge = self::scoreBadge($review);
            $reviewer = $review['state'] === 'pending' ? $review['reviewer_label'] : null;
            $rows[] = [
                'name' => (string) $reviewYear, 'subtitle' => 'Submitted ' . $this->time($review['submitted_at'], $today),
                'cells' => [$scoreBadge, ['status' => self::badge($review['state']), 'reviewer' => $reviewer], ...$payCells],
                'actions' => $actions,
            ];
            $details[] = [
                'id' => $id, 'year' => $reviewYear, 'scores' => $scoresByLabel, 'score' => $scoreBadge['badge'],
                'scoreTone' => $scoreBadge['tone'],
                'breakdown' => $breakdown, 'reviewer' => $reviewer,
                'percentage' => (int) $review['total_marks'] * 2, 'marks' => (int) $review['total_marks'],
                'submitted' => $this->time($review['submitted_at'], $today),
                'status' => self::badge($review['state']), 'recommendation' => PerformanceRating::decimal((int) $review['recommended_bps']) . '%',
                'ratingNote' => $review['rating_note'], 'pay' => $pay,
                'overrideNote' => $canSeePay ? $review['override_note'] : null, 'decisionNote' => $canSeePay ? $review['decision_note'] : null,
                'decisionDate' => $review['decided_at'] === null ? null : $this->time($review['decided_at'], $today),
                'posted' => $canSeePay && $review['salary_id'] !== null, 'canDecide' => $canReview,
                'canReturn' => $canReview && $actor !== (int) $review['submitted_by'],
                'reviewVersion' => $canReview ? $review['request_key'] : '',
                'baseMinor' => $canReview ? $review['base_minor'] : null,
                'proposedBps' => $canReview ? (int) $review['proposed_bps'] : null,
                'structured' => $canReview && $review['base_profile_id'] !== null,
                'componentBasis' => $canReview ? self::componentBasis($review, $profiles) : [],
            ];
        }
        $salaryPreview = [];
        foreach ($salary as $version) {
            if ($version['currency'] === $currency) {
                $salaryPreview[] = ['month' => substr($version['effective_month'], 0, 7), 'minor' => (int) $version['monthly_minor']];
            }
        }
        $bandLabels = [];
        $maximum = 100;
        foreach (PerformanceRating::BANDS as $minimum => $bps) {
            $range = $minimum === 0 ? 'Below 20%' : "{$minimum}–{$maximum}%";
            $bandLabels[$range] = ['rate' => PerformanceRating::decimal($bps) . '%', 'tone' => self::scoreTone($minimum)];
            $maximum = $minimum - 1;
        }
        return [
            'path' => $path, 'details' => $details, 'latestRating' => $details[0] ?? null,
            'ratingForms' => $editors, 'canSeePay' => $canSeePay, 'currency' => $currency,
            'criteria' => PerformanceRating::CRITERIA, 'bands' => PerformanceRating::BANDS, 'bandLabels' => $bandLabels,
            'salaryPreview' => array_reverse($salaryPreview), 'components' => EmployeePayrollProfiles::COMPONENTS, 'latestYear' => $year,
            'collection' => [
                'key' => 'employee-performance-reviews', 'heading' => 'Yearly performance history', 'nameColumn' => 'Review year',
                'columns' => ['Score', 'Review status', ...($canSeePay ? ['Increment', 'Revised monthly pay'] : [])],
                'cellViews' => [
                    1 => 'App\Modules\Performance\Views\review_status',
                    2 => 'App\Modules\Performance\Views\pay_cell',
                    3 => 'App\Modules\Performance\Views\pay_cell',
                ],
                'rows' => $rows, 'responsiveRows' => true,
                'empty' => $canRate
                    ? 'No reviews yet. Choose Add yearly rating to score the five criteria and preview the recommended increment.'
                    : 'No annual ratings have been recorded.',
            ],
        ];
    }

    private static function componentBasis(array $review, array $profiles): array
    {
        // Use the profile captured by the proposal rather than a later salary structure.
        $profile = $profiles[$review['base_profile_id']] ?? null;
        $base = (int) $review['base_minor'];
        if ($profile === null || $base <= 0 || (int) $profile['salary_id'] !== (int) $review['base_salary_id']
            || (int) $profile['monthly_minor'] !== $base || $profile['currency'] !== $review['currency']) {
            return [];
        }

        $saved = json_decode($profile['components'], true);
        $basis = [];
        foreach (array_keys(EmployeePayrollProfiles::COMPONENTS) as $key) {
            $amount = $saved[$key] ?? null;
            if (! is_int($amount) || $amount < 0) {
                return [];
            }
            $basis[$key] = $amount;
        }
        return array_sum($basis) === $base ? $basis : [];
    }

    private function ratingForm(string $id, int $year, string $month, string $minMonth, array $review = [], array $scores = [], bool $canSeePay = false): array
    {
        return compact('id', 'year', 'month', 'minMonth', 'scores') + [
            'key' => bin2hex(random_bytes(16)), 'previous' => $review['id'] ?? '',
            'reviewVersion' => ($review['state'] ?? null) === 'pending' ? $review['request_key'] : '',
            'assignedReviewer' => (int) ($review['assigned_reviewer_id'] ?? 0),
            'note' => $review['rating_note'] ?? '',
            'title' => match ($review['state'] ?? null) {
                'pending' => 'Edit yearly rating', 'returned' => 'Revise yearly rating', default => 'Add yearly rating',
            },
            'override' => $canSeePay && (int) $review['proposed_bps'] !== (int) $review['recommended_bps']
                ? PerformanceRating::decimal((int) $review['proposed_bps']) : '',
            'overrideNote' => $canSeePay ? ($review['override_note'] ?? '') : '',
        ];
    }

    private static function score(array $review): string
    {
        $total = (int) $review['total_marks'];
        return "$total / 50 · " . $total * 2 . '%';
    }

    private static function badge(string $state): array
    {
        return ['badge' => PerformanceRating::STATES[$state], 'tone' => match ($state) {
            'approved' => 'success', 'pending', 'returned' => 'warning', 'rejected' => 'danger', default => 'neutral',
        }];
    }

    private static function scoreBadge(array $review): array
    {
        return ['badge' => self::score($review), 'tone' => self::scoreTone((int) $review['total_marks'] * 2)];
    }

    private static function scoreTone(int $percentage): string
    {
        return match (true) {
            $percentage >= 80 => 'success',
            $percentage >= 60 => 'info',
            $percentage >= 20 => 'warning',
            default => 'neutral',
        };
    }

    private function money(mixed $minor, string $currency): string
    {
        return $minor === null ? 'Salary unavailable' : EmployeePayrollProfilePresenter::money((int) $minor, $currency);
    }

    private function time(string $utc, DateTimeImmutable $today): string
    {
        return (new DateTimeImmutable($utc))->setTimezone($today->getTimezone())->format('d-m-Y');
    }
}
