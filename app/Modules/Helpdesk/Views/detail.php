<div class="helpdesk-detail-top">
    <a class="button quiet action-button" href="<?= esc($back, 'attr') ?>">Back to helpdesk</a>
    <div class="helpdesk-detail-status">
        <span class="helpdesk-reference"><?= esc($reference) ?></span>
        <?= view('components/record_cell', ['recordCell' => $status], ['saveData' => false]) ?>
    </div>
</div>
<div class="helpdesk-detail-layout">
    <section class="card record-panel helpdesk-request-details" aria-labelledby="helpdesk-details-heading">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Request details', 'headingId' => 'helpdesk-details-heading',
        ]], ['saveData' => false]) ?>
        <dl class="helpdesk-detail-facts">
            <div><dt>Employee</dt><dd><?= esc($employee) ?></dd></div>
            <div><dt>Branch</dt><dd><?= esc($branch) ?></dd></div>
            <div><dt>Category</dt><dd><?= esc($category) ?></dd></div>
            <?php if ($opened !== ''): ?><div><dt>Opened</dt><dd><?= esc($opened) ?></dd></div><?php endif ?>
            <div><dt>Last updated</dt><dd><?= esc($updated) ?></dd></div>
        </dl>
    </section>
    <section class="card record-panel helpdesk-thread" aria-labelledby="helpdesk-conversation-heading">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Conversation', 'headingId' => 'helpdesk-conversation-heading', 'meta' => $conversationMeta,
        ]], ['saveData' => false]) ?>
        <?php if ($messages === []): ?>
            <p class="empty-state">No messages have been recorded.</p>
        <?php else: ?>
            <ol class="helpdesk-conversation">
                <?php foreach ($messages as $message): ?>
                    <li data-sender="<?= esc($message['role'], 'attr') ?>">
                        <span class="helpdesk-message-icon"><?= view('components/icon', ['icon' => $message['icon']], ['saveData' => false]) ?></span>
                        <article>
                            <header>
                                <strong><?= esc($message['sender']) ?></strong>
                                <time datetime="<?= esc($message['iso'], 'attr') ?>"><?= esc($message['time']) ?></time>
                                <?php if ($message['status'] !== null): ?>
                                    <?= view('components/record_cell', ['recordCell' => $message['status']], ['saveData' => false]) ?>
                                <?php endif ?>
                            </header>
                            <p><?= esc($message['message']) ?></p>
                        </article>
                    </li>
                <?php endforeach ?>
            </ol>
        <?php endif ?>
    </section>
</div>
<?php if ($actions !== []): ?>
    <section class="card org-editor" id="support-reply" data-record-editor tabindex="-1">
        <h2>Update request</h2>
        <?= form_open($path, ['class' => 'stack'], compact('revision')) ?>
            <label><?= esc(workspace_text('Action')) ?>
                <select name="status" required>
                    <?php foreach ($actions as $code => $label): ?>
                        <option value="<?= esc($code, 'attr') ?>"><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label><?= esc(workspace_text('Message')) ?><textarea name="message" rows="5" minlength="3" maxlength="2000" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Save update')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
