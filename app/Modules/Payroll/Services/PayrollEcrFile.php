<?php

namespace App\Modules\Payroll\Services;

use DateTimeImmutable;
use DomainException;

final class PayrollEcrFile
{
    private const HEADERS = ['employee_id', 'gross_wages', 'epf_wages', 'eps_wages', 'edli_wages', 'eps_contribution', 'ncp_days', 'refund'];
    private const DELIMITER = '#~#';

    public function template(array $report): string
    {
        $body = implode(',', self::HEADERS) . "\r\n";
        foreach ($report['ecrRoster'] as $id => $person) {
            $body .= "$id,,,,,,,\r\n";
        }
        return $body;
    }

    public function generate(array $report, string $supplement): string
    {
        if ($report['ecrRoster'] === [] || strlen($supplement) > 2000000) {
            throw new DomainException('Choose a current monthly PF workpaper and an ECR supplement up to 2 MB.');
        }
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, str_starts_with($supplement, "\xef\xbb\xbf") ? substr($supplement, 3) : $supplement);
        rewind($stream);
        $provided = [];
        try {
            if (fgetcsv($stream, 0, ',', '"', '') !== self::HEADERS) {
                throw new DomainException('Use the supplement template for the selected monthly PF workpaper.');
            }
            while (($line = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($line === [null]) {
                    continue;
                }
                $id = filter_var($line[0] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (count($line) !== count(self::HEADERS) || $id === false || ! isset($report['ecrRoster'][$id]) || isset($provided[$id])) {
                    throw new DomainException('The supplement contains an unknown, repeated or incomplete employee row.');
                }
                $provided[$id] = $this->amounts(array_slice($line, 1));
            }
        } finally {
            fclose($stream);
        }
        if (count($provided) !== count($report['ecrRoster'])) {
            throw new DomainException('Add the missing employees from the selected PF workpaper.');
        }
        $days = (int) (new DateTimeImmutable($report['period'] . '-01'))->format('t');
        $lines = [];
        $seen = [];
        foreach ($report['ecrRoster'] as $id => $person) {
            [$gross, $epf, $eps, $edli, $epsContribution, $nonContribution, $refund] = $provided[$id];
            $uan = $person['uan'];
            $member = trim($person['name']);
            if (! preg_match('/\A\d{12}\z/', $uan) || isset($seen[$uan])
                || $member === '' || mb_strlen($member) > 100 || str_contains($member, self::DELIMITER) || preg_match('/[\x00-\x1f\x7f]/', $member)) {
                throw new DomainException('Check the member name and unique UAN for employee #' . $id . '.');
            }
            if ($person['employee'] % 100 !== 0 || $person['employer'] % 100 !== 0) {
                throw new DomainException('The locked contributions for employee #' . $id . ' must be in whole rupees for ECR.');
            }
            $employee = intdiv($person['employee'], 100);
            $employer = intdiv($person['employer'], 100);
            if ($epf > $gross || $eps > $epf || $edli > $epf || $employee > $gross || $epsContribution > $employer
                || ($eps === 0 && $epsContribution > 0) || $nonContribution > $days || ($gross === 0 && $nonContribution !== $days)) {
                throw new DomainException('Check wages, EPS split and non-contribution days for employee #' . $id . '.');
            }
            $seen[$uan] = true;
            $lines[] = implode(self::DELIMITER, [$uan, $member, $gross, $epf, $eps, $edli, $employee, $epsContribution,
                $employer - $epsContribution, $nonContribution, $refund]);
        }
        $file = implode("\r\n", $lines) . "\r\n";
        if (strlen($file) > 2000000) {
            throw new DomainException('The ECR text exceeds 2 MB. Prepare the appropriate establishment groups.');
        }
        return $file;
    }

    private function amounts(array $values): array
    {
        $amounts = [];
        foreach ($values as $value) {
            if (! is_string($value) || ! preg_match('/\A\d{1,10}\z/', trim($value))) {
                throw new DomainException('Enter all ECR wage and contribution fields in whole rupees and NCP in whole days.');
            }
            $amounts[] = (int) trim($value);
        }
        return $amounts;
    }
}
