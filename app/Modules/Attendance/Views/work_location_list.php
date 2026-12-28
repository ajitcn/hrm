<ul class="self-work-location-list">
    <?php foreach ($records as $record): ?>
        <li data-location-tone="<?= esc($record['badge']['tone'], 'attr') ?>"<?= isset($record['anchor']) ? ' id="' . esc($record['anchor'], 'attr') . '"' : '' ?>>
            <div class="self-work-location-row-heading">
                <div class="self-work-location-title">
                    <span class="self-work-location-icon"><?= view('components/icon', ['icon' => 'pin'], ['saveData' => false]) ?></span>
                    <div class="self-work-location-name">
                        <strong><?= esc($record['label']) ?></strong>
                        <?php if (isset($record['reference'])): ?>
                            <span class="self-work-location-reference"><?= esc($record['reference']) ?></span>
                        <?php elseif (! empty($record['address'])): ?>
                            <span class="self-work-location-address"><?= esc($record['address']) ?></span>
                        <?php endif ?>
                    </div>
                </div>
                <?= view('components/record_cell', ['recordCell' => $record['badge']], ['saveData' => false]) ?>
            </div>
            <dl class="self-work-location-facts">
                <div><dt><?= isset($record['reference']) ? 'Requested dates' : 'Availability' ?></dt><dd><?= esc($record['period']) ?></dd></div>
                <?php if (isset($record['submitted'])): ?>
                    <div><dt>Submitted</dt><dd><time datetime="<?= esc($record['submitted']['iso'], 'attr') ?>"><?= esc($record['submitted']['label']) ?></time></dd></div>
                <?php endif ?>
                <?php if (isset($record['radius'])): ?>
                    <div><dt>Radius</dt><dd><?= esc($record['radius']) ?></dd></div>
                <?php endif ?>
            </dl>
            <?php if (isset($record['href'])): ?>
                <div class="self-work-location-row-actions">
                    <?= view('components/record_action', ['recordAction' => [
                        'label' => isset($record['reviewNote']) ? 'View HR note' : 'View request',
                        'href' => isset($record['reviewNote']) ? '#' . $record['anchor'] . '-review' : $record['href'],
                        'editor' => isset($record['reviewNote']),
                        'ariaLabel' => 'View ' . $record['reference'] . ' for ' . $record['label'],
                        'icon' => 'arrow', 'quiet' => true, 'compact' => true,
                    ]], ['saveData' => false]) ?>
                </div>
                <?php if (isset($record['reviewNote'])): ?>
                    <?= view('components/request_review_dialog', ['reviewDialog' => [
                        'id' => $record['anchor'] . '-review',
                        'context' => $record['label'] . ' · ' . $record['reference'],
                        'notes' => ['HR review note' => $record['reviewNote']],
                        'detailsUrl' => $record['href'],
                    ]], ['saveData' => false]) ?>
                <?php endif ?>
            <?php endif ?>
        </li>
    <?php endforeach ?>
</ul>
