<?php

declare(strict_types=1);

namespace App\Contracts;

use App\External\SyncResult;

interface ExternalDataImporterInterface
{
    /** Short stable identifier used on the CLI and in the sync log (for example "hrrp"). */
    public function key(): string;

    /**
     * Downloads the dataset and atomically replaces the locally stored copy.
     * Must leave existing data untouched if anything fails.
     */
    public function sync(): SyncResult;
}
