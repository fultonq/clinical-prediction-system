<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\External\ExternalDataException;
use App\External\ExternalDataSyncService;
use App\External\Http\CurlHttpClient;
use App\External\Importer\CdcPlacesImporter;
use App\Foundation\FileLogger;
use InvalidArgumentException;

final class ExternalDataPolicyTest
{
    use AssertsTrait;

    private function expectRefusal(string $url): void
    {
        $client = new CurlHttpClient(['data.cms.gov', 'data.cdc.gov'], 5);
        try {
            $client->getJson($url);
        } catch (ExternalDataException $e) {
            return; // Refused before any socket is opened, so this test never needs a network.
        }
        throw new \RuntimeException("Expected {$url} to be refused");
    }

    public function testRefusesPlainHttp(): void
    {
        $this->expectRefusal('http://data.cms.gov/provider-data/api/1/x');
    }

    public function testRefusesHostsOutsideAllowlist(): void
    {
        $this->expectRefusal('https://example.com/data.json');
        $this->expectRefusal('https://data.cms.gov.evil.example/data.json');
        $this->expectRefusal('https://evil.example/?u=data.cms.gov');
    }

    public function testSyncRecordsFailureInLogAndReportsIt(): void
    {
        $http = new FakeHttpClient(['/api/views/' => new ExternalDataException('data.cdc.gov returned HTTP 404.')]);
        $repo = new FakeExternalRepository();
        $importer = new CdcPlacesImporter($http, $repo, [
            'dataset_id' => 'zzzz-zzzz', 'base_url' => 'https://data.cdc.gov', 'page_size' => 100, 'measures' => ['DIABETES'],
        ]);
        $service = new ExternalDataSyncService([$importer], $repo, new FileLogger(sys_get_temp_dir() . '/external_test.log'));

        $results = $service->sync('places');

        $this->assertSame(false, $results[0]->success);
        $this->assertSame('failed', $repo->log[0]['status']);
        $this->assertSame('places', $repo->log[0]['source']);
    }

    public function testUnknownSourceIsRejected(): void
    {
        $repo = new FakeExternalRepository();
        $service = new ExternalDataSyncService([], $repo, new FileLogger(sys_get_temp_dir() . '/external_test.log'));
        try {
            $service->sync('nope');
        } catch (InvalidArgumentException) {
            return;
        }
        throw new \RuntimeException('Expected unknown source to be rejected');
    }
}
