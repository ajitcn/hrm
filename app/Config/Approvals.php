<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

final class Approvals extends BaseConfig
{
    // This applies only when a request is submitted. Existing routes remain snapshots.
    public bool $singleLevel = true;
}
