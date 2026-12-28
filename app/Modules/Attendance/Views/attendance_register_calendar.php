<?php foreach ($months as $month): ?>
    <section class="attendance-calendar-month">
        <h3><?= esc($month['heading']) ?></h3>
        <table class="attendance-calendar-grid" aria-label="<?= esc($month['heading'] . ' attendance', 'attr') ?>"<?= $register ? ' role="table"' : '' ?>>
            <thead<?= $register ? ' role="rowgroup"' : '' ?>>
                <tr<?= $register ? ' role="row"' : '' ?>>
                    <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday): ?>
                        <th scope="col"<?= $register ? ' role="columnheader"' : '' ?>><?= esc($weekday) ?></th>
                    <?php endforeach ?>
                </tr>
            </thead>
            <tbody<?= $register ? ' role="rowgroup"' : '' ?>>
                <?php foreach ($month['weeks'] as $week): ?>
                    <tr<?= $register ? ' role="row"' : '' ?>>
                        <?php foreach ($week as $day): ?>
                            <?php if ($day === null): ?><td class="attendance-calendar-blank"></td><?php continue ?><?php endif ?>
                            <td<?= $day['today'] ? ' class="attendance-calendar-today"' : '' ?><?= $register ? ' role="cell" data-day-tone="' . esc($day['tone'], 'attr') . '"' : '' ?> data-has-records="<?= $day['records'] > 0 ? 'true' : 'false' ?>">
                                <div class="attendance-calendar-date">
                                    <time datetime="<?= esc($day['date'], 'attr') ?>"<?= $day['today'] ? ' aria-current="date"' : '' ?><?= $register ? ' aria-label="' . esc($day['label'], 'attr') . '"' : '' ?>>
                                        <span class="attendance-calendar-number"><?= esc($day['number']) ?></span>
                                        <span class="attendance-calendar-full-date"><?= esc($day['label']) ?></span>
                                    </time>
                                    <?php if ($day['href'] !== null): ?>
                                        <a href="<?= esc($day['href'], 'attr') ?>" aria-label="<?= esc('View attendance for ' . $day['label'], 'attr') ?>">
                                            <span class="attendance-calendar-records-label">View records</span>
                                            <?php if ($register): ?><?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?><?php endif ?>
                                        </a>
                                    <?php endif ?>
                                </div>
                                <?php if ($day['records'] === 0): ?>
                                    <span class="muted attendance-calendar-empty">No records</span>
                                <?php elseif ($team): ?>
                                    <div class="attendance-calendar-day-totals">
                                        <dl class="attendance-calendar-punches">
                                            <div data-attendance-measure="Total work"><dt>Total work</dt><dd><?= esc($day['time']) ?></dd></div>
                                        </dl>
                                        <p class="muted attendance-calendar-count"><?= (int) $day['records'] ?> <?= $day['records'] === 1 ? 'record' : 'records' ?></p>
                                    </div>
                                <?php else: ?>
                                    <ul class="attendance-calendar-entries">
                                        <?php foreach ($day['entries'] as $entry): ?>
                                            <li>
                                                <?= view('components/record_cell', ['recordCell' => $entry['status']], ['saveData' => false]) ?>
                                                <span class="muted"><?= esc($entry['branch']) ?></span>
                                                <dl class="attendance-calendar-punches">
                                                    <?php foreach ($entry['punches'] as $label => $punch): ?>
                                                        <div<?= $punch === '—' ? '' : ' data-attendance-measure="' . esc($punch === 'Open' ? 'Open session' : $label, 'attr') . '"' ?>><dt><?= esc($label) ?></dt><dd><?= esc($punch) ?></dd></div>
                                                    <?php endforeach ?>
                                                </dl>
                                                <?php if ($register && $entry['review'] !== null): ?>
                                                    <small class="attendance-calendar-review-note">Needs verification · <?= esc($entry['review']) ?></small>
                                                <?php endif ?>
                                                <?php if ($entry['corrected']): ?><small class="muted">Approved correction</small><?php endif ?>
                                            </li>
                                        <?php endforeach ?>
                                    </ul>
                                <?php endif ?>
                                <?php if ($register && $day['tags'] !== []): ?>
                                    <div class="attendance-calendar-tags">
                                        <?php foreach ($day['tags'] as $tag): ?>
                                            <?php if (isset($tag['href'])): ?>
                                                <a class="attendance-calendar-status-link" href="<?= esc($tag['href'], 'attr') ?>" aria-label="<?= esc($tag['ariaLabel'], 'attr') ?>">
                                                    <?= view('components/record_cell', ['recordCell' => $tag], ['saveData' => false]) ?>
                                                </a>
                                            <?php elseif ($team): ?>
                                                <?= view('components/record_cell', ['recordCell' => $tag], ['saveData' => false]) ?>
                                            <?php endif ?>
                                        <?php endforeach ?>
                                    </div>
                                <?php endif ?>
                            </td>
                        <?php endforeach ?>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </section>
<?php endforeach ?>
