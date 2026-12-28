<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
    'afterToolbar' => view('components/record_status_tabs', ['tabs' => $statusTabs, 'label' => 'Announcement status'], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>

<?php if ($canPublish): ?>
    <section class="card org-editor" id="announcement-new" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('New announcement')) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $key]) ?>
            <label>Title<input name="title" minlength="3" maxlength="120" required></label>
            <label>Message<textarea name="message" rows="4" minlength="3" maxlength="2000" required></textarea></label>
            <div class="field-pair">
                <label>Branch<select name="branch_id">
                    <?php if ($canPublishCompanyWide): ?><option value="">All branches</option><?php endif ?>
                    <?php foreach ($branches as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>"><?= esc($branch['name']) ?></option>
                    <?php endforeach ?>
                </select></label>
                <label>Department<select name="department_id">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= (int) $department['id'] ?>"><?= esc($department['name']) ?></option>
                    <?php endforeach ?>
                </select></label>
            </div>
            <label>Schedule for later (<?= esc($timeZone) ?>)<input type="text" data-date-picker="datetime-local" name="schedule"></label>
            <?php if ($policyReady): ?>
                <label class="check-line"><input type="checkbox" name="requires_ack" value="1"> Require employees to acknowledge this policy</label>
            <?php endif ?>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit">Save announcement</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php foreach ($rows as $row): ?>
    <section class="card org-editor" id="view-notice-<?= (int) $row['id'] ?>" data-record-editor tabindex="-1">
        <h2><?= esc($row['title']) ?></h2>
        <div class="hr-announcement-preview">
            <div class="announcement-preview-labels">
                <?= view('components/record_cell', ['recordCell' => $row['statusBadge']], ['saveData' => false]) ?>
                <span class="badge badge-neutral"><?= esc($row['type']) ?></span>
            </div>
            <dl class="configuration-facts">
                <div><dt>Audience</dt><dd><?= esc($row['audience']) ?></dd></div>
                <div><dt>Publish time</dt><dd><?= esc($row['time']) ?></dd></div>
                <?php if ($row['archiveTime'] !== null): ?><div><dt>Archived at</dt><dd><?= esc($row['archiveTime']) ?></dd></div><?php endif ?>
            </dl>
            <section class="announcement-preview-message">
                <h3>Message</h3>
                <p class="hr-record-message"><?= esc($row['message']) ?></p>
            </section>
            <?php if ($row['receiptUrl'] !== null): ?>
                <div class="announcement-preview-receipts">
                    <span><?= (int) $row['ackCount'] ?> recorded <?= $row['ackCount'] === 1 ? 'acknowledgment' : 'acknowledgments' ?></span>
                    <?= view('components/record_action', ['recordAction' => [
                        'label' => 'View acknowledgments', 'href' => $row['receiptUrl'], 'icon' => 'audit', 'quiet' => true,
                    ]], ['saveData' => false]) ?>
                </div>
            <?php endif ?>
        </div>
    </section>
    <?php if ($row['action']): ?>
        <section class="card org-editor" id="archive-notice-<?= (int) $row['id'] ?>" data-record-editor tabindex="-1">
            <h2>Archive announcement</h2>
            <p><?= esc($row['title']) ?></p>
            <?= form_open($row['archivePath'], ['class' => 'stack']) ?>
                <label>Reason<textarea name="reason" rows="2" minlength="3" maxlength="120" required></textarea></label>
                <div class="workspace-actions">
                    <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                    <button type="submit">Archive announcement</button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endif ?>
<?php endforeach ?>
