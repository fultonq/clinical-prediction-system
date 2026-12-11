<?php

declare(strict_types=1);

namespace App\External;

use App\Contracts\ExternalDataImporterInterface;
use App\Contracts\ExternalDataRepositoryInterface;
use App\Contracts\LoggerInterface;
use InvalidArgumentException;

/**
 * Runs importers and records every attempt (success or failure) in the sync log.
 * This is the only place that triggers network access.
 */
final readonly class ExternalDataSyncService
{
    /** @param list<ExternalDataImporterInterface> $importers */
    public function __construct(
        private array $importers,
        private ExternalDataRepositoryInterface $repository,
        private LoggerInterface $logger
    ) {}

    /** @return list<string> */
    public function availableSources(): array
    {
        return array_map(static fn (ExternalDataImporterInterface $i): string => $i->key(), $this->importers);
    }

    /**
     * @param string $source A source key or "all".
     * @return list<SyncResult>
     */
    public function sync(string $source = 'all'): array
    {
        $source = strtolower($source);
        $selected = array_values(array_filter(
            $this->importers,
            static fn (ExternalDataImporterInterface $i): bool => $source === 'all' || $i->key() === $source
        ));

        if ($selected === []) {
            throw new InvalidArgumentException("Unknown source '{$source}'. Available: all, " . implode(', ', $this->availableSources()));
        }

        $results = [];
        foreach ($selected as $importer) {
            $result = $importer->sync();
            $this->repository->logSync($result->toLogEntry());
            $level = $result->success ? 'info' : 'error';
            $this->logger->{$level}("External data sync [{$result->source}] " . ($result->success ? 'succeeded.' : 'failed.'), [
                'dataset_id' => $result->datasetId,
                'rows'       => $result->rowCount,
                'message'    => $result->message,
            ]);
            $results[] = $result;
        }

        return $results;
    }
}
