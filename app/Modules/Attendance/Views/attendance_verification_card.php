<li data-org-record class="attendance-verification-card">
    <header>
        <?= view('App\Modules\Attendance\Views\attendance_review_identity', ['row' => $row], ['saveData' => false]) ?>
        <?= view('components/record_cell', ['recordCell' => $row['cells'][6]], ['saveData' => false]) ?>
    </header>
    <dl>
        <?php foreach ([0 => 'Working hours', 1 => 'Worked days', 3 => 'Absent days', 2 => 'Leave days', 4 => 'Days off', 5 => 'Late / early'] as $index => $label): ?>
            <div<?= $index === 0 ? ' class="attendance-verification-hours"' : '' ?>>
                <dt><?= esc($label) ?></dt>
                <dd><?= esc($row['cells'][$index]) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
    <footer><?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?></footer>
</li>
