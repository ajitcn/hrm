<?php if ($fields === []): ?>
    <p class="muted">No supported profile fields were recorded for this request.</p>
<?php else: ?>
    <ul class="profile-request-comparison" aria-label="Requested changes">
        <?php foreach ($fields as $field): ?>
            <li>
                <strong><?= esc($field['label']) ?></strong>
                <dl>
                    <div>
                        <dt>At submission</dt>
                        <dd><?= esc($field['before']) ?></dd>
                    </div>
                    <div>
                        <dt>Requested</dt>
                        <dd<?= $field['cleared'] ? ' class="profile-request-cleared"' : '' ?>><?= esc($field['after']) ?></dd>
                    </div>
                </dl>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
