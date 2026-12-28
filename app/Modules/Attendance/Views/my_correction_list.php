<div class="table-wrap self-correction-table" role="region" aria-labelledby="my-corrections-heading" tabindex="0">
    <table role="table">
        <thead role="rowgroup">
            <tr role="row">
                <th scope="col" role="columnheader">Request</th>
                <th scope="col" role="columnheader">Tap In</th>
                <th scope="col" role="columnheader">Tap Out</th>
                <th scope="col" role="columnheader">Status</th>
                <th scope="col" role="columnheader">Details</th>
            </tr>
        </thead>
        <tbody role="rowgroup">
            <?php foreach ($requests as $request): ?>
                <tr role="row">
                    <th scope="row" role="rowheader">
                        <strong><?= esc($request['typeLabel']) ?></strong>
                        <small><time datetime="<?= esc($request['work_date'], 'attr') ?>"><?= esc($request['dateLabel']) ?></time> · <?= esc($request['zoneLabel']) ?></small>
                    </th>
                    <td role="cell" data-punch="in">
                        <span class="correction-mobile-label">Tap In</span>
                        <dl>
                            <div><dt>Recorded</dt><dd><?= esc($request['originalStart']) ?></dd></div>
                            <div><dt><?= esc($request['timeLabel']) ?></dt><dd><?= esc($request['proposedStart']) ?></dd></div>
                        </dl>
                    </td>
                    <td role="cell" data-punch="out">
                        <span class="correction-mobile-label">Tap Out</span>
                        <dl>
                            <div><dt>Recorded</dt><dd><?= esc($request['originalEnd']) ?></dd></div>
                            <div><dt><?= esc($request['timeLabel']) ?></dt><dd><?= esc($request['proposedEnd']) ?></dd></div>
                        </dl>
                    </td>
                    <td role="cell" class="correction-list-status">
                        <?= view('components/record_cell', ['recordCell' => ['badge' => $request['personalStatus'], 'tone' => $request['statusTone']]], ['saveData' => false]) ?>
                    </td>
                    <td role="cell" class="correction-list-details">
                        <?= view('components/record_action', ['recordAction' => [
                            'label' => $request['decision_reason'] === null ? 'View request' : 'View HR note',
                            'href' => '#' . $request['detailsId'],
                            'ariaLabel' => 'View ' . $request['typeLabel'] . ' for ' . $request['dateLabel'],
                            'quiet' => true, 'compact' => true, 'editor' => true,
                        ]], ['saveData' => false]) ?>
                    </td>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>
</div>
