<div class="attendance-map-radius">
    <label>Radius (km)
        <input type="text" name="radius_km" inputmode="decimal" value="<?= esc($radius, 'attr') ?>"
            placeholder="e.g. 2.5" aria-describedby="<?= esc($helpId, 'attr') ?>"
            <?= ! empty($showSetupGuidance) ? 'required' : '' ?>>
    </label>
    <div class="attendance-map-presets" data-attendance-radius-presets role="group" aria-label="Radius choices">
        <?php foreach ($radiusPresets as $preset): ?>
            <button type="button" class="quiet" data-attendance-radius="<?= esc($preset, 'attr') ?>"
                aria-pressed="<?= $preset === $radius ? 'true' : 'false' ?>"><?= esc($preset) ?> km</button>
        <?php endforeach ?>
    </div>
    <p class="muted field-help" id="<?= esc($helpId, 'attr') ?>">
        Use up to three decimal places, such as 2.5 or 2,5.
        <?php if (! empty($showSetupGuidance)): ?>The red circle shows where this employee can Tap In or Tap Out.<?php endif ?>
    </p>
</div>
