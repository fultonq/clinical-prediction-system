<?php

declare(strict_types=1);

namespace App\External;

final readonly class SyncResult
{
    public function __construct(
        public string $source,
        public string $datasetId,
        public ?string $datasetTitle,
        public ?string $sourceModified,
        public int $rowCount,
        public bool $success,
        public ?string $message = null
    ) {}

    /** @return array{source: string, dataset_id: string, dataset_title: ?string, source_modified: ?string, row_count: int, status: string, message: ?string} */
    public function toLogEntry(): array
    {
        return [
            'source'          => $this->source,
            'dataset_id'      => $this->datasetId,
            'dataset_title'   => $this->datasetTitle,
            'source_modified' => $this->sourceModified,
            'row_count'       => $this->rowCount,
            'status'          => $this->success ? 'success' : 'failed',
            'message'         => $this->message,
        ];
    }
}
