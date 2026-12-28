<div class="my-request-identity">
    <span class="my-request-icon"><?= view('components/icon', ['icon' => $row['icon']], ['saveData' => false]) ?></span>
    <div class="my-request-copy">
        <span class="my-request-title"><?= esc($row['name']) ?></span>
        <span class="my-request-detail">
            <?php if ($row['subtitle'] !== ''): ?><span><?= esc($row['subtitle']) ?></span><?php endif ?>
            <span class="my-request-reference"><?= esc($row['reference']) ?></span>
        </span>
    </div>
</div>
