<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title) ?></title>
    <style>
        body { color: #1f2937; font: 14px system-ui, sans-serif; margin: 2rem; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #cbd5e1; padding: .5rem; text-align: left; }
        th { background: #f1f5f9; }
        tr { break-inside: avoid; }
        @media print { body { margin: 0; } }
    </style>
    <?= view('components/theme_document', [], ['saveData' => false]) ?>
</head>
<body>
    <h1><?= esc($title) ?></h1>
    <p><?= esc($organization . ' · ' . display_date($start) . ' to ' . display_date($end)) ?></p>
    <?= view('App\Modules\Reports\Views\report_table', compact('columns', 'rows'), ['saveData' => false]) ?>
</body>
</html>
