<li data-org-record class="attendance-daily-card">
    <header>
        <?= view('App\Modules\Attendance\Views\attendance_review_identity', ['row' => $row], ['saveData' => false]) ?>
        <?= view('App\Modules\Attendance\Views\attendance_daily_statuses', ['recordCell' => $row['cells'][0]], ['saveData' => false]) ?>
    </header>
    <dl>
        <?php foreach ([2 => 'Tap In', 3 => 'Tap Out'] as $index => $label): ?>
            <div data-punch-direction="<?= esc($row['cells'][$index]['direction'], 'attr') ?>">
                <dt><?= esc($label) ?></dt>
                <dd><?= view('App\Modules\Attendance\Views\attendance_daily_punch', ['recordCell' => $row['cells'][$index]], ['saveData' => false]) ?></dd>
            </div>
        <?php endforeach ?>
        <div><dt>Working hours</dt><dd><?= view('components/record_cell', ['recordCell' => $row['cells'][4]], ['saveData' => false]) ?></dd></div>
        <div><dt>Shift</dt><dd><?= esc($row['cells'][1]) ?></dd></div>
        <?php if ($row['cells'][5] !== []): ?>
            <div class="attendance-daily-card-notes"><dt>Notes</dt><dd><?= view('components/record_cell', ['recordCell' => $row['cells'][5]], ['saveData' => false]) ?></dd></div>
        <?php endif ?>
    </dl>
    <?php if ($row['actions'] !== []): ?>
        <footer><?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?></footer>
    <?php endif ?>
</li>
