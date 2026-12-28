<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($slip['title']) ?></title>
    <style>
        body { color: #20222a; font: 14px/1.5 system-ui, sans-serif; margin: 2rem auto; max-width: 53rem; padding: 0 1rem; }
        header { border-bottom: 1px solid #cbd2db; margin-bottom: 1rem; }
        h1 { font-size: 1.55rem; margin: .35rem 0; }
        dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .75rem; }
        dt, th { font-weight: 650; }
        dd { margin: 0; overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #dce1e7; padding: .45rem; text-align: left; }
        th:last-child, td:last-child { text-align: right; white-space: nowrap; }
        .totals { padding-top: .6rem; border-top: 2px solid #303843; }
        @media print { body { margin: 0; max-width: none; } .print-help { display: none; } tr { break-inside: avoid; } }
    </style>
    <?= view('components/theme_document', [], ['saveData' => false]) ?>
</head>
<body>
    <p class="print-help">Use your browser’s Print command to print or save this payslip as PDF.</p>
    <header>
        <strong><?= esc($slip['company']) ?></strong>
        <h1><?= esc($slip['title']) ?></h1>
        <p><?= esc($slip['reference']) ?><?php if (! $slip['published']): ?> · Unpublished<?php endif ?></p>
    </header>
    <dl>
        <?php foreach ($slip['facts'] as $label => $value): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
        <?php endforeach ?>
    </dl>
    <table>
        <thead><tr><th scope="col"><?= esc(workspace_text('Component')) ?></th><th scope="col">Type</th><th scope="col"><?= esc(workspace_text('Amount')) ?></th></tr></thead>
        <tbody>
            <?php foreach ($slip['lines'] as $line): ?>
                <tr><td><?= esc($line['label']) ?></td><td><?= esc($line['type']) ?></td><td><?= esc($line['amount']) ?></td></tr>
            <?php endforeach ?>
        </tbody>
    </table>
    <dl class="totals">
        <?php foreach ($slip['totals'] as $label => $value): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
        <?php endforeach ?>
    </dl>
</body>
</html>
