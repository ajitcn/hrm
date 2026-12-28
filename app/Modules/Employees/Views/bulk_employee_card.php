<li data-org-record class="bulk-employee-card">
    <?= view('App\Modules\Employees\Views\bulk_employee_identity', ['row' => $row, 'card' => true], ['saveData' => false]) ?>
    <dl>
        <div>
            <dt>Home branch</dt>
            <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][0]], ['saveData' => false]) ?></dd>
        </div>
        <div>
            <dt>Designation</dt>
            <dd><?= esc($row['cells'][1]) ?></dd>
        </div>
    </dl>
</li>
