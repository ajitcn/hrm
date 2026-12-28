<?php if ($ratingNotice !== null): ?><p class="feedback" role="status"><?= esc($ratingNotice) ?></p><?php endif ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if ($employees !== []): ?>
    <section class="card org-editor" id="choose-performance-employee" data-record-editor tabindex="-1">
        <h2>Choose employee</h2>
        <?= form_open(site_url($path . '/employee') . '#performance-new', ['method' => 'get', 'class' => 'stack', 'data-performance-employee-picker' => '']) ?>
            <label data-employee-select>Employee
                <select name="employee" required>
                    <option value="">Select an active employee</option>
                    <?php foreach ($employees as $employee): ?>
                        <option value="<?= (int) $employee['id'] ?>"><?= esc($employee['label']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <details class="performance-employee-picker" data-employee-picker hidden>
                <summary class="button quiet">
                    <?= view('components/icon', ['icon' => 'people'], ['saveData' => false]) ?>
                    <span data-employee-choice>Select an active employee</span>
                    <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                </summary>
                <div class="performance-employee-options">
                    <label>Search employees
                        <input type="search" placeholder="Name, employee number, or branch" autocomplete="off" data-employee-search>
                    </label>
                    <ul class="performance-employee-results" data-employee-results aria-label="Matching employees"></ul>
                    <p class="muted" data-employee-no-results role="status" hidden>No employees match your search.</p>
                </div>
            </details>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit">Open rating form</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
