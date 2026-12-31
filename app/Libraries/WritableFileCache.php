<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Cache\Handlers\FileHandler;

final class WritableFileCache extends FileHandler
{
    public function isSupported(): bool
    {
        // Windows ACLs can allow file creation while is_writable() rejects the directory.
        // Repeat CI's constructor probe before allowing a fallback to the dummy cache.
        return parent::isSupported() || (is_windows() && is_really_writable($this->path));
    }
}
