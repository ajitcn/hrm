<li data-org-record class="attendance-register-card">
    <header>
        <div class="attendance-register-card-date">
            <?= view('components/record_cell', ['recordCell' => $row['cells'][0]], ['saveData' => false]) ?>
            <?= view('components/record_cell', ['recordCell' => $row['cells'][1]], ['saveData' => false]) ?>
        </div>
        <?= view('App\Modules\Attendance\Views\attendance_review_identity', ['row' => $row], ['saveData' => false]) ?>
    </header>
    <dl>
        <?php foreach ([2 => 'Tap In', 3 => 'Tap Out', 4 => 'Working hours', 5 => 'Shift and notes'] as $index => $label): ?>
            <div<?= $index === 5 ? ' class="attendance-register-card-notes"' : '' ?><?= $index === 3 ? ' data-attendance-measure="Tap Out"' : '' ?>>
                <dt><?= esc($label) ?></dt>
                <dd><?= view('App\Modules\Attendance\Views\attendance_history_fact', ['recordCell' => $row['cells'][$index]], ['saveData' => false]) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
</li>
