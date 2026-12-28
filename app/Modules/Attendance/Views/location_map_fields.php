<?php
$showSetupGuidance = $showSetupGuidance ?? false;
$compactMapControls = $compactMapControls ?? false;
?>
<fieldset class="stack attendance-map-fields"<?= $compactMapControls ? ' data-compact-map-controls' : '' ?><?= $showSetupGuidance ? ' aria-label="Location pin"' : '' ?>>
    <?php if (! $showSetupGuidance): ?>
        <legend><?= esc($mapLegend ?? 'Attendance area') ?></legend>
    <?php endif ?>
    <div class="attendance-map-search" data-attendance-map-search="<?= esc($row['searchUrl'], 'attr') ?>"
        data-attendance-map-mode="<?= esc($mapSearch['mode'], 'attr') ?>"
        data-attendance-manual-address="<?= $mapSearch['manualAddressSearch'] ? '1' : '0' ?>"
        data-attendance-plus-reference="<?= esc($mapSearch['plusReference'], 'attr') ?>">
        <?php if (isset($row['branchMapLink'])): ?>
            <button type="button" class="quiet" data-attendance-branch-map-link="<?= esc($row['branchMapLink'], 'attr') ?>">Use branch map link</button>
        <?php endif ?>
        <?php if ($showSetupGuidance): ?>
            <?= view('App\Modules\Attendance\Views\location_map_query', compact('mapSearch', 'showSetupGuidance'), ['saveData' => false]) ?>
            <details class="attendance-location-map-options" data-location-map-options>
                <summary><?= esc(workspace_text('Map options')) ?></summary>
                <div class="attendance-location-option-body">
                    <?= view('App\Modules\Attendance\Views\location_map_options', compact('mapSearch', 'showSetupGuidance', 'compactMapControls'), ['saveData' => false]) ?>
                    <?= view('App\Modules\Attendance\Views\location_map_utilities', compact('row', 'showSetupGuidance'), ['saveData' => false]) ?>
                </div>
            </details>
            <p class="muted field-help" role="status" data-attendance-map-search-status hidden></p>
            <ul class="attendance-map-results" aria-label="Location suggestions" data-attendance-map-results hidden></ul>
        <?php else: ?>
            <?= view('App\Modules\Attendance\Views\location_map_options', compact('mapSearch', 'showSetupGuidance', 'compactMapControls'), ['saveData' => false]) ?>
        <?php endif ?>
    </div>
    <div class="attendance-location-map" data-attendance-map
        data-map-provider="<?= esc($row['mapProvider'] ?? 'auto', 'attr') ?>"
        data-tile-url="<?= esc($map->tileUrl, 'attr') ?>"
        data-tile-attribution="<?= esc($map->tileAttribution, 'attr') ?>"
        data-google-maps-key="<?= esc($map->googleMapsBrowserKey, 'attr') ?>"
        data-google-maps-id="<?= esc($map->googleMapsId, 'attr') ?>"
        data-initial-latitude="<?= esc($initialCentre['latitude'], 'attr') ?>"
        data-initial-longitude="<?= esc($initialCentre['longitude'], 'attr') ?>"
        data-detail-zoom="<?= (int) $mapDetailZoom ?>"
        role="region" aria-label="Choose the attendance area on the map"></div>
    <p class="muted field-help" data-attendance-map-status role="status">Loading map…</p>
    <?php if ($showSetupGuidance): ?>
        <p class="attendance-location-pin-status" data-location-pin-status data-pin-state="pending" role="status" tabindex="-1"><?= esc(workspace_text('Click the map or search to set a pin.')) ?></p>
    <?php elseif (isset($mapLegend)): ?>
        <p class="muted field-help attendance-map-adjustment"><?= esc(workspace_text('Click the map or drag the pin.')) ?></p>
    <?php endif ?>
    <?php if (isset($mapSearch['sources']['branches'])): ?>
        <section class="attendance-branch-reference" aria-label="Selected branch pin" data-attendance-branch-reference hidden>
            <p class="attendance-branch-reference-label">Selected branch pin</p>
            <strong data-attendance-branch-name></strong>
            <p class="attendance-address-text" data-attendance-branch-address></p>
            <a data-attendance-branch-pin-link target="_blank" rel="noopener noreferrer"></a>
        </section>
    <?php endif ?>
    <?php if ($chooseRadius ?? true): ?>
        <?= view('App\Modules\Attendance\Views\location_radius_fields', [
            'radius' => $row['radius'], 'radiusPresets' => $row['radiusPresets'],
            'helpId' => $row['editor'] . '-radius-help',
        ], ['saveData' => false]) ?>
    <?php endif ?>
    <?php if (! $showSetupGuidance): ?>
        <?= view('App\Modules\Attendance\Views\location_map_utilities', compact('row', 'showSetupGuidance'), ['saveData' => false]) ?>
    <?php endif ?>
</fieldset>
