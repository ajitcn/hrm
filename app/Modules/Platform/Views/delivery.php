<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?>Tenant delivery settings<?= $this->endSection() ?>
<?= $this->section('page_description') ?>Manage tenant plans, notification channels, and Stripe subscriptions.<?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?= view('components/record_action', ['recordAction' => $tenant === 0
        ? ['label' => 'Add tenant', 'href' => site_url('admin/tenants') . '#tenant-form', 'icon' => 'plus']
        : ['label' => 'Edit delivery profile', 'href' => '#delivery-profile', 'editor' => true, 'icon' => 'edit'],
    ], ['saveData' => false]) ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Email & SMTP', 'meta' => 'Platform sender for invitations and announcements',
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => 'Configure SMTP', 'icon' => 'mail', 'href' => site_url('admin/delivery/smtp'), 'quiet' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
</section>
<?php if ($tenant === 0): ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Tenant plan']], ['saveData' => false]) ?>
        <p class="empty-state">Create a tenant to set its plan and configure notification delivery.</p>
    </section>
<?php else: ?>
<section class="card record-panel" aria-labelledby="tenant-plan-heading">
    <?php ob_start(); ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => 'Tenant'], ['saveData' => false]) ?>
            <form method="get" action="<?= esc(site_url('admin/delivery'), 'attr') ?>">
                <label><?= esc(workspace_text('Tenant')) ?><select name="tenant">
                    <?php foreach ($tenants as $id => $name): ?>
                        <option value="<?= (int) $id ?>"<?= $tenant === (int) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select></label>
                <div class="workspace-actions">
                    <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                    <?php if ($activeFilterCount > 0): ?>
                        <a class="button quiet" href="<?= esc(site_url('admin/delivery'), 'attr') ?>"><?= esc(lang('Workspace.reset')) ?></a>
                    <?php endif ?>
                </div>
            </form>
        </details>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Tenant plan', 'headingId' => 'tenant-plan-heading', 'meta' => $tenantName, 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <dl class="configuration-facts tenant-plan-facts">
        <?php foreach ($planFacts as $label => $value): ?>
            <div>
                <dt><?= esc(workspace_text($label)) ?></dt>
                <dd><?= view('components/record_cell', ['recordCell' => $value], ['saveData' => false]) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
</section>

<div class="tenant-delivery-panels">
    <section class="card record-panel" aria-labelledby="tenant-notifications-heading">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Notification delivery', 'headingId' => 'tenant-notifications-heading',
        ]], ['saveData' => false]) ?>
        <dl class="tenant-delivery-status">
            <?php foreach ($deliveryStates as $label => $state): ?>
                <div>
                    <dt><?= esc($label) ?></dt>
                    <dd><?= view('components/record_cell', ['recordCell' => $state], ['saveData' => false]) ?></dd>
                    <?php if (isset($state['detail'])): ?><dd class="muted"><?= esc($state['detail']) ?></dd><?php endif ?>
                </div>
            <?php endforeach ?>
        </dl>
    </section>
    <section class="card record-panel" aria-labelledby="tenant-stripe-heading">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Stripe subscription', 'headingId' => 'tenant-stripe-heading',
            'controls' => view('components/record_actions', ['actions' => $billingActions, 'recordName' => 'Stripe subscription'], ['saveData' => false]),
        ]], ['saveData' => false]) ?>
        <dl class="tenant-delivery-status">
            <div>
                <dt>Subscription status</dt>
                <dd><?= view('components/record_cell', ['recordCell' => $stripeStatus], ['saveData' => false]) ?></dd>
            </div>
            <?php if ($stripeEnabled): ?>
                <div><dt>Stripe mode</dt><dd><?= esc($stripeMode) ?></dd></div>
            <?php endif ?>
        </dl>
    </section>
</div>
<?php endif ?>

<?php if ($tenant > 0): ?>
    <section class="card org-editor" id="delivery-profile" data-record-editor tabindex="-1">
        <h2>Edit delivery profile</h2>
        <p class="muted"><?= esc($tenantName) ?></p>
        <?= form_open('admin/delivery/' . $tenant, ['class' => 'stack'], ['revision' => (string) ($profile['revision'] ?? 0)]) ?>
            <div class="field-pair">
                <label>Plan code<input name="plan_code" maxlength="40" value="<?= esc($profile['plan_code'] ?? '', 'attr') ?>"></label>
                <label>Active employee limit <small>0 for unlimited</small><input type="number" name="seat_limit" min="0" max="1000000" value="<?= esc((string) ($profile['seat_limit'] ?? 0), 'attr') ?>" required></label>
            </div>
            <label><?= esc(workspace_text('Billing cycle')) ?><select name="billing_cycle">
                <?php foreach ($cycles as $code => $label): ?>
                    <option value="<?= esc($code, 'attr') ?>"<?= $code === ($profile['billing_cycle'] ?? 'none') ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select></label>
            <?php if ($planReady): ?>
                <input type="hidden" name="plan_controls" value="1">
                <fieldset class="org-permissions">
                    <legend>Plan access</legend>
                    <label><input type="checkbox" name="enforce_plan" value="1" <?= empty($profile['enforce_plan']) ? '' : 'checked' ?>> Enforce seat limit and selected modules</label>
                    <?php foreach ($moduleChoices as $module => $label): ?>
                        <label><input type="checkbox" name="plan_modules[]" value="<?= esc($module, 'attr') ?>" <?= in_array($module, $enabledModules, true) ? 'checked' : '' ?>><?= esc($label) ?></label>
                    <?php endforeach ?>
                </fieldset>
            <?php endif ?>
            <fieldset class="org-permissions">
                <legend>Requested notification channels</legend>
                <?php foreach ($channels as $code => $label): ?>
                    <label><input type="checkbox" name="channels[]" value="<?= esc($code, 'attr') ?>"<?= in_array($code, $desired, true) ? ' checked' : '' ?>><?= esc($label) ?></label>
                <?php endforeach ?>
            </fieldset>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" minlength="3" maxlength="160" required></textarea></label>
            <div class="workspace-actions"><button type="submit">Save preferences</button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($canLinkStripe): ?>
    <section class="card org-editor" id="stripe-link" data-record-editor tabindex="-1">
        <h2>Link a Stripe subscription</h2>
        <p>Use the subscription ID for <?= esc($tenantName) ?> from the Stripe <?= esc(strtolower($stripeMode)) ?> dashboard.</p>
        <?= form_open("admin/delivery/$tenant/stripe", ['class' => 'stack']) ?>
            <label>Stripe subscription ID<input name="subscription_id" maxlength="100" placeholder="sub_" required></label>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" minlength="3" maxlength="160" required></textarea></label>
            <div class="workspace-actions"><button type="submit">Link subscription</button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?= $this->endSection() ?>
