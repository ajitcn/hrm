<table>
    <thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?= esc($column) ?></th><?php endforeach ?></tr></thead>
    <tbody>
        <?php foreach ($rows as $row): ?>
            <tr><?php foreach ($row as $value): ?><td><?= esc((string) $value) ?></td><?php endforeach ?></tr>
        <?php endforeach ?>
    </tbody>
</table>
