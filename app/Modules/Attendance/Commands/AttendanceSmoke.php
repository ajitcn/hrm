<?php

namespace App\Modules\Attendance\Commands;

use App\Modules\Attendance\Services\Attendance;
use CodeIgniter\CLI\BaseCommand;
use DateTimeImmutable;
use DomainException;
use RuntimeException;

final class AttendanceSmoke extends BaseCommand
{
    protected $group = 'Development';
    protected $name = 'hrm:smoke-attendance';
    protected $description = 'Verifies attendance using two synthetic accounts in a development database.';

    public function run(array $params)
    {
        if (ENVIRONMENT !== 'development' || count($params) !== 2
            || ! str_ends_with((string) config('Database')->default['database'], '-smoke.sqlite')) {
            throw new RuntimeException('Use a disposable development database ending in -smoke.sqlite and two demo emails.');
        }

        $db = db_connect();
        $service = new Attendance($db);
        [$first, $second] = array_map(static function (string $email) use ($service): array {
            if (! preg_match('/\Aemployee-[a-f0-9]{8}@example\.test\z/', $email)) {
                throw new RuntimeException('Use demo employee emails.');
            }
            $user = auth()->getProvider()->findByCredentials(['email' => $email]);
            return ($user === null ? null : $service->employee((int) $user->id))
                ?? throw new RuntimeException('Synthetic employee not found.');
        }, $params);
        if ($first['tenant_id'] === $second['tenant_id']) {
            throw new RuntimeException('Select employees from separate demo tenants.');
        }

        $time = new DateTimeImmutable('2026-12-08T20:00:00Z');
        $in = bin2hex(random_bytes(16));
        $out = bin2hex(random_bytes(16));
        $report = 'Prepared the demo branch schedule.';
        $service->tapIn($first, $in, $time);
        $service->tapIn($first, $in, $time);
        $session = $service->open($first);
        if ($session === null || $session['work_date'] !== '2026-12-09' || $service->recent($second) !== []) {
            throw new RuntimeException('Attendance date or tenant isolation check failed.');
        }
        $id = (int) $session['id'];
        $this->expectDenied(fn () => $service->tapIn($first, bin2hex(random_bytes(16)), $time));
        $this->expectDenied(fn () => $service->tapOut($second, $id, $out, $report, $time));
        $this->expectDenied(fn () => $service->tapOut($first, $id, $out, 'x', $time));
        $service->tapOut($first, $id, $out, $report, $time->modify('+2 hours'));
        $service->tapOut($first, $id, $out, $report, $time->modify('+3 hours'));
        $this->expectDenied(fn () => $service->tapOut($first, $id, $out, 'Different report', $time));
        $service->tapIn($first, $in, $time);
        $recent = $service->recent($first);
        if ($service->open($first) !== null || count($recent) !== 1
            || $recent[0]['work_report'] !== $report || $recent[0]['out_utc'] !== '2026-12-08T22:00:00+00:00') {
            throw new RuntimeException('Checkout persistence or replay check failed.');
        }
        $service->tapIn($second, bin2hex(random_bytes(16)), $time);
        $blankSession = (int) $service->open($second)['id'];
        $blankKey = bin2hex(random_bytes(16));
        $service->tapOut($second, $blankSession, $blankKey, '', $time->modify('+1 hour'));
        $service->tapOut($second, $blankSession, $blankKey, '', $time->modify('+2 hours'));
        $blankCheckout = $service->recent($second)[0];
        if ($service->open($second) !== null || $blankCheckout['work_report'] !== ''
            || $blankCheckout['out_utc'] !== '2026-12-08T21:00:00+00:00') {
            throw new RuntimeException('Optional-summary checkout or replay check failed.');
        }
        echo "Passed: tenant isolation, India business date, duplicate taps, optional summary and checkout replay.\n";
        return EXIT_SUCCESS;
    }

    private function expectDenied(callable $action): void
    {
        try {
            $action();
        } catch (DomainException) {
            return;
        }
        throw new RuntimeException('An invalid attendance operation unexpectedly succeeded.');
    }
}
