<ul class="history audit-list">
        <?php foreach ($events as $event): ?>
            <li>
                <div class="heading-row">
                    <strong><?= esc($event['title']) ?></strong>
                    <?= view('components/record_cell', ['recordCell' => $event['badge']], ['saveData' => false]) ?>
                </div>
                <span class="muted"><time datetime="<?= esc($event['occurred_at'], 'attr') ?>"><?= esc($event['dateLabel']) ?></time>
                · <?= esc($event['actorLabel']) ?> · Record #<?= esc($event['subject_id']) ?>
                <?php if ($event['company_id'] !== null): ?> · Company #<?= esc($event['company_id']) ?><?php endif ?>
                <?php if ($event['branch_id'] !== null): ?> · Branch #<?= esc($event['branch_id']) ?><?php endif ?></span>
                <details><summary>View change</summary>
                    <strong>Before</strong><pre><?= esc($event['before_json'] ?? '—') ?></pre>
                    <strong>After</strong><pre><?= esc($event['after_json'] ?? '—') ?></pre>
                </details>
            </li>
        <?php endforeach ?>
</ul>
