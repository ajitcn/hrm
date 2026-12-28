<section class="card record-panel holiday-month">
    <?php ob_start(); ?>
        <nav class="workspace-actions" aria-label="Calendar month">
            <?php if ($calendar['previous'] !== null): ?>
                <a class="button quiet action-button" href="<?= esc($calendar['previous'], 'attr') ?>" aria-label="Previous month">Previous</a>
            <?php endif ?>
            <a class="button quiet action-button" href="<?= esc($calendar['today'], 'attr') ?>">Today</a>
            <?php if ($calendar['next'] !== null): ?>
                <a class="button quiet action-button" href="<?= esc($calendar['next'], 'attr') ?>" aria-label="Next month"><?= esc(workspace_text('Next')) ?></a>
            <?php endif ?>
        </nav>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $calendar['heading'], 'headingId' => 'holiday-month-heading', 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <div class="holiday-month-legend">
        <span class="badge status-active"><?= esc(workspace_text('Holiday')) ?></span>
        <span class="badge holiday-month-event"><?= esc(workspace_text('Event')) ?></span>
        <?php if ($canCreate): ?><span class="muted">Select a date to add an entry.</span><?php endif ?>
    </div>
    <div class="table-wrap holiday-month-grid" role="region" aria-labelledby="holiday-month-heading" tabindex="0">
        <table aria-labelledby="holiday-month-heading">
            <thead><tr>
                <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $day): ?>
                    <th scope="col"><?= esc($day) ?></th>
                <?php endforeach ?>
            </tr></thead>
            <tbody>
                <?php foreach ($calendar['weeks'] as $week): ?>
                    <tr>
                        <?php foreach ($week as $day): ?>
                            <?php if ($day === null): ?>
                                <td class="holiday-month-blank"></td>
                            <?php else: ?>
                                <td<?= $day['today'] ? ' class="holiday-month-today"' : '' ?>>
                                    <?php if ($canCreate): ?>
                                        <a class="holiday-month-date" href="#holiday-form" data-editor-trigger
                                            data-editor-date="<?= esc($day['date'], 'attr') ?>" aria-label="<?= esc('Add entry for ' . $day['label'], 'attr') ?>"
                                            <?= $day['today'] ? 'aria-current="date"' : '' ?>>
                                            <time datetime="<?= esc($day['date'], 'attr') ?>"><?= (int) $day['number'] ?></time>
                                            <span class="holiday-month-plus" aria-hidden="true">+</span>
                                        </a>
                                    <?php else: ?>
                                        <time class="holiday-month-date" datetime="<?= esc($day['date'], 'attr') ?>"
                                            <?= $day['today'] ? 'aria-current="date"' : '' ?>><?= (int) $day['number'] ?></time>
                                    <?php endif ?>
                                    <?php if ($day['entries'] !== []): ?>
                                        <ul class="holiday-month-entries">
                                            <?php foreach ($day['entries'] as $entry): ?>
                                                <li>
                                                    <?php if ($entry['editor'] !== null): ?>
                                                        <a class="holiday-month-entry <?= esc($entry['colorClass'], 'attr') ?>"
                                                            href="<?= esc($entry['editor'], 'attr') ?>" data-editor-trigger
                                                            aria-label="<?= esc($entry['label'], 'attr') ?>" title="<?= esc($entry['label'], 'attr') ?>"><?= esc($entry['name']) ?></a>
                                                    <?php else: ?>
                                                        <span class="holiday-month-entry <?= esc($entry['colorClass'], 'attr') ?>"
                                                            title="<?= esc($entry['label'], 'attr') ?>"><?= esc($entry['label']) ?></span>
                                                    <?php endif ?>
                                                </li>
                                            <?php endforeach ?>
                                        </ul>
                                    <?php endif ?>
                                </td>
                            <?php endif ?>
                        <?php endforeach ?>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>
</section>
