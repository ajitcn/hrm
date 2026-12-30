<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Models\AttendanceMonthReviewModel;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

final class PayrollAttendanceEvidence
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function assess(array $scope, array $company, array $snapshot, int $actor, DateTimeImmutable $now, ?array $current = null): array
    {
        $period = substr($snapshot['month'], 0, 7);
        $month = AttendanceMonthReview::start($period, $company['timezone']);
        $branches = array_column((new OrganizationReadModel($this->db))->branches($scope), null, 'id');
        $receipts = (new AttendanceMonthReviewModel($this->db))->latestForBranches($scope, array_keys($branches), $snapshot['month']);
        $planned = array_fill_keys(array_column($snapshot['people'], 'branchId'), true);
        $reviewer = new AttendanceMonthReview($this->db);
        $current ??= (new PayrollDraftRuns($this->db))->preview($scope, $company, $month);
        $sameRoster = self::roster($snapshot['people']) === self::roster($current['people']);
        $block = match (true) {
            ! $sameRoster => 'The employee roster changed. Capture a current payroll draft before continuing.',
            $now < $month->modify('+1 month') => 'The company payroll month has not ended.',
            default => null,
        };

        $facts = [];
        foreach ($branches as $id => $branch) {
            $start = AttendanceMonthReview::start($period, $branch['timezone']);
            $report = $reviewer->report($scope, (int) $id, $start, $actor, true);
            $hasEvidence = $report['people'] !== [];
            if (! $hasEvidence && ! isset($planned[$id])) {
                continue;
            }
            $receipt = $receipts[$id] ?? null;
            $ready = $receipt !== null && $receipt['state'] === 'reviewed' && hash_equals($receipt['source_hash'], $report['hash']);
            $state = AttendanceMonthReview::payrollState($report, $receipt, $start, $now);
            if ($state !== AttendanceMonthReview::READY) {
                $block ??= $branch['name'] . ' · ' . match ($state) {
                    AttendanceMonthReview::OPEN => 'The branch payroll month has not ended.',
                    AttendanceMonthReview::REOPENED => 'Complete the reopened attendance review.',
                    default => 'Resolve outstanding attendance exceptions in month-end.',
                };
            } else {
                // Preserve existing worksheet hashes and keep empty branches out of absence inference.
                $state = ! $hasEvidence ? 'No recorded activity' : ($ready ? 'Review verified' : $state);
            }
            $facts[(int) $id] = [
                'id' => (int) $id, 'name' => $branch['name'], 'timezone' => $branch['timezone'],
                'status' => $state, 'hash' => $report['hash'], 'receiptId' => $ready ? (int) $receipt['id'] : null,
                'receiptRevision' => $ready ? (int) $receipt['revision'] : null,
            ];
        }
        ksort($facts);
        $evidence = ['timezone' => $company['timezone'], 'branches' => $facts];
        return $evidence + ['block' => $block, 'hash' => hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR))];
    }

    public static function verified(?string $status): bool
    {
        return in_array($status, ['Review verified', AttendanceMonthReview::READY], true);
    }

    public static function label(string $status): string
    {
        return match ($status) {
            'Review verified' => AttendanceMonthReview::READY,
            'No recorded activity' => 'Ready for payroll · No recorded activity',
            default => $status,
        };
    }

    public static function roster(array $people): array
    {
        return array_map(static fn (array $person): array => array_intersect_key($person, array_flip([
            'id', 'draft', 'branchId', 'joined', 'active', 'lifecycle',
        ])), $people);
    }
}
