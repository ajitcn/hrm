<?php

namespace App\Modules\Approvals\Services;

final class EmployeeRequestStatus
{
    // The same raw state can describe different milestones in individual workflows.
    public const GROUPS = [
        'review' => ['label' => 'Awaiting review', 'tone' => 'warning',
            'states' => ['pending', 'final_review', 'cancel_pending'], 'byType' => ['task' => ['completed']]],
        'changes' => ['label' => 'Changes requested', 'tone' => 'attention',
            'byType' => ['expense' => ['returned'], 'task' => ['assigned', 'in_progress', 'blocked']]],
        'approved' => ['label' => 'Approved', 'tone' => 'success', 'states' => ['approved']],
        'progress' => ['label' => 'In progress', 'tone' => 'info',
            'states' => ['started', 'arrived', 'payroll'], 'byType' => ['field-duty' => ['completed']]],
        'completed' => ['label' => 'Completed', 'tone' => 'success',
            'states' => ['reviewed', 'paid', 'settled'], 'byType' => ['field-duty' => ['returned']]],
        'declined' => ['label' => 'Declined or rejected', 'tone' => 'danger', 'states' => ['declined', 'rejected', 'cancel_rejected']],
        'closed' => ['label' => 'Withdrawn, cancelled or closed', 'tone' => 'neutral'],
    ];

    public const DEFAULT_GROUP = 'closed';
}
