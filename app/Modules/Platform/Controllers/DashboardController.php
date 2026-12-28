<?php

namespace App\Modules\Platform\Controllers;

use App\Modules\Platform\Models\PlatformReadModel;
use App\Modules\Platform\Services\PlatformOverviewPresenter;

final class DashboardController extends PlatformController
{
    public function overview()
    {
        $overview = (new PlatformReadModel(db_connect()))->overview();
        return $this->page('overview', (new PlatformOverviewPresenter())->prepare($overview));
    }
}
