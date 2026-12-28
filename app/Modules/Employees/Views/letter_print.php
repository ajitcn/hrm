<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title) ?></title>
    <style>
        body { color: #20222a; font: 16px/1.55 system-ui, sans-serif; margin: 3rem auto; max-width: 48rem; padding: 0 1.5rem; }
        header { border-bottom: 1px solid #d0d3db; margin-bottom: 2rem; }
        h1 { font-size: 1.65rem; margin: .5rem 0; }
        dt { font-weight: 600; }
        dd { margin: 0 0 .7rem; }
        footer { margin-top: 4rem; }
        @media print { body { margin: 0; } .print-help { display: none; } }
    </style>
    <?= view('components/theme_document', [], ['saveData' => false]) ?>
</head>
<body>
    <p class="print-help">Use your browser’s Print command to print or save as PDF.</p>
    <header><strong><?= esc($company) ?></strong><h1><?= esc($title) ?></h1><p><?= esc(display_date($today)) ?></p></header>
    <main>
        <p><?= esc($intro) ?></p>
        <dl>
            <?php foreach ($fields as $label => $value): ?><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd><?php endforeach ?>
        </dl>
    </main>
    <footer>Authorized signatory ________________________</footer>
</body>
</html>
