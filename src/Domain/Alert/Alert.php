<?php

declare(strict_types=1);

namespace App\Domain\Alert;

use App\Domain\Enum\AlertSeverity;

/**
 * One derived notification. Alerts are computed on demand from live state; they are never stored.
 * `sensitive` alerts expose operational posture (security configuration, log details) and are
 * only returned to authenticated administrators.
 */
final readonly class Alert
{
    public function __construct(
        public string $id,
        public AlertSeverity $severity,
        public string $category,   // system | data | model | clinical | security
        public string $title,
        public string $message,
        public string $timestamp,  // ISO-8601
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
        public bool $sensitive = false
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id'           => $this->id,
            'severity'     => $this->severity->value,
            'category'     => $this->category,
            'title'        => $this->title,
            'message'      => $this->message,
            'timestamp'    => $this->timestamp,
            'action_label' => $this->actionLabel,
            'action_url'   => $this->actionUrl,
        ];
    }
}
