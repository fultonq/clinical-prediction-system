<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\ExternalDataRepositoryInterface;
use App\Contracts\HttpClientInterface;
use App\External\ExternalDataException;

/** Serves canned responses by URL substring and records every request. No network access. */
final class FakeHttpClient implements HttpClientInterface
{
    /** @var list<array{url: string, query: array<string, scalar>, body: ?array<string, mixed>}> */
    public array $requests = [];

    /** @param array<string, array<mixed>|ExternalDataException> $responses keyed by URL substring */
    public function __construct(private array $responses) {}

    public function getJson(string $url, array $query = [], ?array $jsonBody = null): array
    {
        $this->requests[] = ['url' => $url, 'query' => $query, 'body' => $jsonBody];

        foreach ($this->responses as $needle => $response) {
            if (str_contains($url, $needle)) {
                if ($response instanceof ExternalDataException) {
                    throw $response;
                }
                // A list of pages is consumed one request at a time.
                if (isset($response['__pages'])) {
                    $page = array_shift($this->responses[$needle]['__pages']);

                    return $page ?? [];
                }

                return $response;
            }
        }

        throw new ExternalDataException("FakeHttpClient: no canned response for {$url}");
    }
}

final class FakeExternalRepository implements ExternalDataRepositoryInterface
{
    /** @var list<array<string, mixed>> */
    public array $hrrpRows = [];
    /** @var list<array<string, mixed>> */
    public array $placesRows = [];
    /** @var list<array<string, mixed>> */
    public array $log = [];

    public function replaceHrrpMeasures(array $rows): int
    {
        $this->hrrpRows = $rows;

        return count($rows);
    }

    public function replacePlacesCounties(array $rows): int
    {
        $this->placesRows = $rows;

        return count($rows);
    }

    public function logSync(array $entry): void
    {
        $this->log[] = $entry;
    }

    public function getLatestSyncStatus(): array { return []; }
    public function getHrrpNationalBenchmarks(): array { return []; }
    public function getPlacesPrevalence(?string $stateAbbr = null): array { return []; }
    public function getPlacesStates(): array { return []; }
}
