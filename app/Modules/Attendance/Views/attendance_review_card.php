<li data-org-record class="attendance-review-card" data-session-tone="<?= esc($row['cells'][4]['tone'], 'attr') ?>">
    <header class="attendance-card-header">
        <div class="attendance-card-topline">
            <div class="attendance-card-date">
                <?= view('components/icon', ['icon' => 'calendar'], ['saveData' => false]) ?>
                <?= view('components/record_cell', ['recordCell' => $row['cells'][0]], ['saveData' => false]) ?>
            </div>
            <?= view('components/record_cell', ['recordCell' => $row['cells'][4]], ['saveData' => false]) ?>
        </div>
        <?= view('App\Modules\Attendance\Views\attendance_review_identity', ['row' => $row], ['saveData' => false]) ?>
    </header>
    <dl class="attendance-review-card-punches">
        <?php foreach ([1 => 'Tap In', 2 => 'Tap Out'] as $index => $label): ?>
            <div data-punch-direction="<?= esc($row['cells'][$index]['direction'], 'attr') ?>">
                <dt>
                    <?= view('components/icon', ['icon' => $index === 1 ? 'arrow' : 'exit'], ['saveData' => false]) ?>
                    <?= esc($label) ?>
                </dt>
                <dd><?= view('App\Modules\Attendance\Views\attendance_review_punch', ['recordCell' => $row['cells'][$index]], ['saveData' => false]) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
    <footer>
        <dl class="attendance-card-duration">
            <div>
                <dt><?= view('components/icon', ['icon' => 'clock'], ['saveData' => false]) ?> Elapsed</dt>
                <dd>
                    <?php if ($row['cells'][3] !== ''): ?>
                        <?= esc($row['cells'][3]) ?>
                    <?php else: ?>
                        <?= $row['cells'][4]['tone'] === 'warning' ? 'Pending Tap Out' : 'Unavailable' ?>
                    <?php endif ?>
                </dd>
            </div>
        </dl>
        <?= view('components/record_actions', ['actions' => $row['actions'] ?? [], 'recordName' => $row['name']], ['saveData' => false]) ?>
    </footer>
</li>
