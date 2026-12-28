<section class="card record-panel self-work-location-detail" id="<?= esc($record['anchor'], 'attr') ?>"
    data-location-tone="<?= esc($record['badge']['tone'], 'attr') ?>" aria-labelledby="selected-location-heading" tabindex="-1">
    <div class="self-work-location-back">
        <?= view('components/record_action', ['recordAction' => $backAction], ['saveData' => false]) ?>
    </div>
    <header class="self-work-location-detail-header">
        <div class="self-work-location-title">
            <span class="self-work-location-icon"><?= view('components/icon', ['icon' => 'pin'], ['saveData' => false]) ?></span>
            <div class="self-work-location-name">
                <span class="self-work-location-reference"><?= esc($record['reference']) ?></span>
                <h2 id="selected-location-heading"><?= esc($record['label']) ?></h2>
            </div>
        </div>
        <div class="self-work-location-statuses">
            <?= view('components/record_cell', ['recordCell' => $record['badge']], ['saveData' => false]) ?>
            <?php if ($record['currentLocation'] !== null): ?>
                <span class="self-work-location-availability" role="group" aria-label="Current attendance availability">
                    <?= view('components/record_cell', ['recordCell' => $record['currentLocation']['badge']], ['saveData' => false]) ?>
                </span>
            <?php endif ?>
        </div>
    </header>
    <?php if ($record['message'] !== null): ?>
        <p class="self-work-location-message"><?= esc($record['message']) ?></p>
    <?php endif ?>
    <dl class="self-work-location-facts self-work-location-detail-facts">
        <div><dt>Requested dates</dt><dd><?= esc($record['period']) ?></dd></div>
        <?php if ($record['submitted'] !== null): ?>
            <div><dt>Submitted</dt><dd><time datetime="<?= esc($record['submitted']['iso'], 'attr') ?>"><?= esc($record['submitted']['label']) ?></time></dd></div>
        <?php endif ?>
        <?php if ($record['reviewed'] !== null): ?>
            <div><dt>Reviewed</dt><dd><time datetime="<?= esc($record['reviewed']['iso'], 'attr') ?>"><?= esc($record['reviewed']['label']) ?></time></dd></div>
        <?php endif ?>
    </dl>
    <?php if ($record['reviewNote'] !== null): ?>
        <div class="self-work-location-decision">
            <h3>HR review note</h3>
            <p><?= esc($record['reviewNote']) ?></p>
        </div>
    <?php endif ?>
    <?php if ($record['currentLocation'] !== null): ?>
        <section class="self-work-location-current" aria-labelledby="current-location-heading">
            <h3 id="current-location-heading">Current attendance location</h3>
            <dl class="self-work-location-facts self-work-location-detail-facts">
                <?php if ($record['currentLocation']['label'] !== $record['label']): ?>
                    <div><dt>Saved name</dt><dd><?= esc($record['currentLocation']['label']) ?></dd></div>
                <?php endif ?>
                <?php if ($record['currentLocation']['address'] !== null): ?>
                    <div><dt>Saved address</dt><dd><?= esc($record['currentLocation']['address']) ?></dd></div>
                <?php endif ?>
                <div><dt>Active dates</dt><dd><?= esc($record['currentLocation']['period']) ?></dd></div>
                <div><dt>Radius</dt><dd><?= esc($record['currentLocation']['radius']) ?></dd></div>
            </dl>
        </section>
    <?php elseif ($record['wasApproved']): ?>
        <p class="self-work-location-message">The current attendance location is unavailable. Check with HR before using it for attendance.</p>
    <?php endif ?>
</section>
