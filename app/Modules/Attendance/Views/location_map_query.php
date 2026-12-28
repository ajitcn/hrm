<div class="attendance-map-search-controls">
    <label>
        <?php if ($showSetupGuidance): ?>
            <span data-location-query-label><?= esc(workspace_text('Address or map pin')) ?></span>
        <?php else: ?>
            <?= ! empty($compactMapControls) ? 'Address or map pin' : 'Address, map link, Plus Code or coordinates' ?>
        <?php endif ?>
        <input type="search" maxlength="4096" autocomplete="off" spellcheck="false" data-attendance-map-query>
    </label>
    <button type="button"<?= $showSetupGuidance ? ' class="quiet"' : '' ?> data-attendance-map-submit>
        <?php if ($mapSearch['mode'] === 'pin' && $mapSearch['manualAddressSearch']): ?><?= esc(workspace_text('Find address')) ?>
        <?php elseif ($mapSearch['mode'] === 'pin'): ?><?= esc(workspace_text('Set pin')) ?>
        <?php else: ?><?= esc(workspace_text('Find on map')) ?>
        <?php endif ?>
    </button>
</div>
