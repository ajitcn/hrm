<?php if (count($mapSearch['sources']) > 1 && ! empty($compactMapControls)): ?>
    <label class="attendance-map-source-select"><?= $showSetupGuidance ? 'Location source' : 'Search in' ?>
        <select data-attendance-map-source-select>
            <?php foreach ($mapSearch['sources'] as $source => $label): ?>
                <option value="<?= esc($source, 'attr') ?>"<?= $source === $mapSearch['mode'] ? ' selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach ?>
        </select>
    </label>
<?php elseif (count($mapSearch['sources']) > 1): ?>
    <div class="attendance-map-sources" role="group" aria-label="Location search source">
        <?php foreach ($mapSearch['sources'] as $source => $label): ?>
            <button type="button" class="quiet" data-attendance-map-source="<?= esc($source, 'attr') ?>"
                aria-pressed="<?= $source === $mapSearch['mode'] ? 'true' : 'false' ?>"><?= esc($label) ?></button>
        <?php endforeach ?>
    </div>
<?php endif ?>
<?php if (! $showSetupGuidance): ?>
    <?= view('App\Modules\Attendance\Views\location_map_query', compact('mapSearch', 'showSetupGuidance', 'compactMapControls'), ['saveData' => false]) ?>
<?php endif ?>
<?php if ($mapSearch['manualAddressSearch'] || isset($mapSearch['sources']['address'])): ?>
    <details data-attendance-address-refine<?= $mapSearch['mode'] === 'branches' ? ' hidden' : '' ?>>
        <summary><?= esc(workspace_text('Refine by city or postcode')) ?></summary>
        <div class="field-pair">
            <label><?= esc(workspace_text('City or village')) ?><input type="text" maxlength="80" autocomplete="off" data-map-search-city></label>
            <label><?= esc(workspace_text('Postcode')) ?><input type="text" maxlength="12" autocomplete="off" data-map-search-postcode></label>
        </div>
    </details>
<?php endif ?>
<?php if (isset($mapSearch['sources']['pin'])): ?>
    <p class="muted field-help" data-attendance-map-hint="pin"<?= $mapSearch['mode'] === 'pin' ? '' : ' hidden' ?>>
        <?php if ($showSetupGuidance && $mapSearch['manualAddressSearch']): ?>
            Search a public or test address, or paste a Google Maps link, Plus Code or coordinates.
        <?php elseif ($showSetupGuidance): ?>
            Paste a Google Maps link, Plus Code or coordinates. Use Google Maps to find a pin from a street address.
        <?php elseif ($mapSearch['manualAddressSearch']): ?>
            Search a public or test address using Photon, or paste a map pin, Plus Code or coordinates.
        <?php else: ?>
            Paste the employee’s map pin, Plus Code or coordinates. For a street address, use Google Maps to find and copy the exact pin.
        <?php endif ?>
    </p>
<?php endif ?>
<?php if (isset($mapSearch['sources']['address'])): ?>
    <p class="muted field-help" data-attendance-map-hint="address"<?= $mapSearch['mode'] === 'address' ? '' : ' hidden' ?>>
        Type the full street address, including city and postcode, or paste a shared map pin.
    </p>
<?php endif ?>
<?php if (isset($mapSearch['sources']['public'])): ?>
    <p class="muted field-help" data-attendance-map-hint="public"<?= $mapSearch['mode'] === 'public' ? '' : ' hidden' ?>>
        <?= $showSetupGuidance ? 'Find a nearby landmark, then move the pin to the exact work location.' : 'Public place searches use Photon. For an employee’s home, search a nearby public landmark or paste the exact pin.' ?>
    </p>
<?php endif ?>
<p class="muted field-help" data-attendance-map-hint="branches"<?= $mapSearch['mode'] === 'branches' ? '' : ' hidden' ?>>
    Filter by branch name, address or postcode. Select a branch with a saved pin.
</p>
<?php if (! $showSetupGuidance): ?>
    <p class="muted field-help" role="status" data-attendance-map-search-status hidden></p>
    <ul class="attendance-map-results" aria-label="Location suggestions" data-attendance-map-results hidden></ul>
<?php endif ?>
<div class="attendance-map-tools">
    <button type="button" class="quiet" data-use-location-centre><?= $showSetupGuidance ? 'Use my device location' : 'Use my current location' ?></button>
    <a href="https://www.google.com/maps/" target="_blank" rel="noopener noreferrer"
        data-attendance-google-search><?= $mapSearch['mode'] === 'pin' ? 'Search address in Google Maps' : 'Open Google Maps separately' ?></a>
</div>
<p class="muted field-help" data-location-centre-status role="status"></p>
