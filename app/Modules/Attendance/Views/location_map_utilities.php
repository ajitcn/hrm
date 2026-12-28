<div class="stack attendance-map-utilities">
    <?php if (isset($row['testUrl'])): ?>
        <details data-attendance-radius-test="<?= esc($row['testUrl'], 'attr') ?>">
            <summary><?= $showSetupGuidance ? 'Test a sample point' : 'Test radius' ?></summary>
            <div class="stack">
                <div class="field-pair">
                    <label>Sample coordinates<input type="text" autocomplete="off" spellcheck="false" data-radius-test-position placeholder="Latitude, longitude"></label>
                    <label>Sample accuracy (metres)<input type="text" inputmode="decimal" data-radius-test-accuracy value="20"></label>
                </div>
                <button type="button" class="quiet" data-radius-test-run><?= esc(workspace_text('Test location')) ?></button>
                <p class="muted field-help" role="status" data-radius-test-result hidden></p>
            </div>
        </details>
    <?php endif ?>
    <details data-attendance-map-coordinates>
        <summary><?= esc(workspace_text('Enter coordinates manually')) ?></summary>
        <div class="field-pair">
            <label>Latitude<input type="number" name="latitude" min="-90" max="90" step="0.000001" inputmode="decimal" value="<?= esc($row['latitude'], 'attr') ?>"></label>
            <label>Longitude<input type="number" name="longitude" min="-180" max="180" step="0.000001" inputmode="decimal" value="<?= esc($row['longitude'], 'attr') ?>"></label>
        </div>
    </details>
</div>
