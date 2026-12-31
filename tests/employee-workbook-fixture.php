<?php

declare(strict_types=1);

use App\Modules\Employees\Services\EmployeeImport;
use App\Modules\Employees\Services\EmployeeWorkbook;

function writeEmployeeDirectory(string $path, array $rows): void
{
    $zip = new ZipArchive();
    check($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Open synthetic workbook');
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $zip->addFromString('xl/workbook.xml', "<workbook xmlns=\"$ns\" xmlns:r=\"$rel\"><sheets><sheet r:id=\"r1\"/></sheets></workbook>");
    $zip->addFromString('xl/_rels/workbook.xml.rels', "<Relationships><Relationship Id=\"r1\" Type=\"$rel/worksheet\" Target=\"worksheets/sheet1.xml\"/></Relationships>");
    $xml = "<worksheet xmlns=\"$ns\"><sheetData>";
    foreach ($rows as $index => $fields) {
        $line = $index + 1;
        $xml .= "<row r=\"$line\">";
        foreach ($fields as $column => $value) {
            $ref = chr(65 + $column) . $line;
            $xml .= is_int($value) ? "<c r=\"$ref\"><v>$value</v></c>"
                : "<c r=\"$ref\" t=\"inlineStr\"><is><t>" . htmlspecialchars($value, ENT_XML1) . '</t></is></c>';
        }
        $xml .= '</row>';
    }
    $zip->addFromString('xl/worksheets/sheet1.xml', $xml . '</sheetData></worksheet>');
    $zip->close();
    clearstatcache();
}

function importEmployeeFixture($db, array $scope, int $actor, array $records): int
{
    $company = $db->table('hr_companies')->where(['tenant_id' => $scope['tenant_id'], 'id' => $scope['company_id']])->get()->getRow()->name;
    $rows = [EmployeeWorkbook::DIRECTORY_HEADERS];
    foreach ($records as [$first, $last, $email, $branch, $start]) {
        $location = $db->table('hr_branches')->where($scope + ['id' => $branch])->get()->getRow()->name ?? 'Outside test scope';
        $rows[] = ['', $first, '', $last, "$first $last", $email, $start, '', '', '', '', $company, $location, '', ''];
    }
    $path = tempnam(WRITEPATH . 'cache', 'directory-');
    try {
        writeEmployeeDirectory($path, $rows);
        $service = new EmployeeImport($db);
        $input = $service->read($path);
        $review = $service->review($scope, $input, null);
        return $service->confirm($scope, $actor, $input, null, $review['signature']);
    } finally {
        unlink($path);
    }
}
