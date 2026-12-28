<div class="correction-comparison">
    <table aria-label="Attendance times for <?= esc($request['dateLabel'], 'attr') ?>">
        <thead>
            <tr>
                <th scope="col"><?= esc($request['zoneLabel']) ?></th>
                <th scope="col">Tap In</th>
                <th scope="col">Tap Out</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <th scope="row">Recorded</th>
                <td><?= esc($request['originalStart']) ?></td>
                <td><?= esc($request['originalEnd']) ?></td>
            </tr>
            <tr>
                <th scope="row"><?= esc($request['timeLabel']) ?></th>
                <td><?= esc($request['proposedStart']) ?></td>
                <td><?= esc($request['proposedEnd']) ?></td>
            </tr>
        </tbody>
    </table>
</div>
