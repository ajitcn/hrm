<section class="card employee-record-summary" aria-label="Employee summary">
    <span class="employee-detail-portrait">
        <img src="<?= esc($summary['photoUrl'], 'attr') ?>" alt="" width="54" height="54" decoding="async"
            <?= $summary['hasPhoto'] ? '' : 'class="employee-detail-placeholder"' ?>>
    </span>
    <div class="employee-record-identity">
        <h2><?= esc($summary['name']) ?></h2>
        <div>
            <?php if ($summary['status'] !== ''): ?>
                <span class="badge employee-status-badge" data-status-tone="<?= esc($summary['statusTone'], 'attr') ?>"><?= esc($summary['status']) ?></span>
            <?php endif ?>
            <?php if ($summary['designation'] !== ''): ?>
                <span class="badge employee-designation-badge"><?= esc($summary['designation']) ?></span>
            <?php endif ?>
            <?php if ($summary['branch'] !== ''): ?>
                <span class="badge employee-branch-badge" title="Home branch"><?= esc($summary['branch']) ?></span>
            <?php endif ?>
            <?php if ($summary['timezone'] !== ''): ?>
                <span class="muted employee-section-timezone"><?= esc($summary['timezone']) ?></span>
            <?php endif ?>
        </div>
    </div>
    <?php if ($summary['metrics'] !== []): ?>
        <dl class="employee-record-metrics employee-section-metrics">
            <?php foreach ($summary['metrics'] as $metric): ?>
                <div data-tone="<?= esc($metric['tone'] ?? 'neutral', 'attr') ?>">
                    <dt>
                        <?php if (isset($metric['url'])): ?>
                            <a href="<?= esc($metric['url'], 'attr') ?>"<?= ! empty($metric['selected']) ? ' aria-current="true"' : '' ?>><?= esc($metric['label']) ?></a>
                        <?php else: ?>
                            <?= esc($metric['label']) ?>
                        <?php endif ?>
                    </dt>
                    <dd><?= esc($metric['value']) ?></dd>
                </div>
            <?php endforeach ?>
        </dl>
    <?php endif ?>
    <?php if ($summary['note'] !== ''): ?>
        <p class="employee-section-note"><?= esc($summary['note']) ?></p>
    <?php endif ?>
    <nav class="employee-section-links" aria-label="Employee section navigation">
        <?php foreach ($summary['links'] as $link): ?>
            <a href="<?= esc($link['href'], 'attr') ?>"<?= ! empty($link['current']) ? ' aria-current="page"' : '' ?>>
                <?= view('components/icon', ['icon' => $link['icon']], ['saveData' => false]) ?> <?= esc($link['label']) ?>
            </a>
        <?php endforeach ?>
    </nav>
</section>
