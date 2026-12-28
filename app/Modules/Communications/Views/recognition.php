<div class="self-recognition-overview">
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Today’s milestones', 'icon' => 'calendar',
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => 'Milestone privacy', 'href' => '#milestone-privacy', 'editor' => true, 'icon' => 'settings', 'quiet' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?php if ($personal === [] && $milestones === []): ?>
        <p class="empty-state">There are no shared milestones today.</p>
    <?php endif ?>
    <ul class="history">
        <?php foreach ($personal as $label): ?><li><strong><?= esc($label) ?></strong> <span class="badge employee-status-badge" data-status-tone="success">Your milestone</span></li><?php endforeach ?>
        <?php foreach ($milestones as $row): ?>
            <li>
                <strong><?= esc($row['name']) ?></strong> <span class="badge badge-neutral"><?= esc($row['label']) ?></span>
                <?= form_open('my-recognition/send', [], ['recipient' => $row['id'], 'kind' => $row['kind']]) ?>
                    <button class="quiet" type="submit">Send a wish</button>
                <?= form_close() ?>
            </li>
        <?php endforeach ?>
    </ul>
</section>
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Messages received', 'icon' => 'mail']], ['saveData' => false]) ?>
    <?php if ($received === []): ?><p class="empty-state">No messages yet.</p><?php endif ?>
    <ul class="history">
        <?php foreach ($received as $row): ?>
            <li><strong><?= esc($row['label']) ?></strong> <span class="muted"><?= esc($row['name']) ?> · <?= esc(display_date($row['date'])) ?></span></li>
        <?php endforeach ?>
    </ul>
</section>
</div>
<section class="card org-editor" id="milestone-privacy" data-record-editor tabindex="-1">
    <h2>Milestone privacy</h2>
    <?= form_open('my-recognition/preferences', ['class' => 'stack']) ?>
        <p>Choose which milestones colleagues in your home branch can see on the day.</p>
        <label class="check-line"><input type="checkbox" name="birthday" value="1" <?= $preferences['birthday'] ? 'checked' : '' ?>> Share birthday</label>
        <label class="check-line"><input type="checkbox" name="anniversary" value="1" <?= $preferences['anniversary'] ? 'checked' : '' ?>> Share work anniversary</label>
        <div><button type="submit">Save privacy settings</button></div>
    <?= form_close() ?>
</section>
<?php if ($peers !== []): ?>
    <section class="card org-editor" id="send-thanks" data-record-editor tabindex="-1">
        <h2>Send thanks</h2>
        <?= form_open('my-recognition/send', ['class' => 'stack']) ?>
            <label>Colleague <select name="recipient" required>
                <option value="">Choose a colleague</option>
                <?php foreach ($peers as $id => $name): ?><option value="<?= (int) $id ?>"><?= esc($name) ?></option><?php endforeach ?>
            </select></label>
            <label>Message <select name="kind">
                <option value="help">Thank you for your help</option>
                <option value="teamwork">Thank you for your teamwork</option>
            </select></label>
            <div><button type="submit">Send thanks</button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
