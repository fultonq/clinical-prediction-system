<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\External\ExternalDataException;
use App\External\Importer\CmsHrrpImporter;

final class CmsHrrpImporterTest
{
    use AssertsTrait;

    /** Rows captured from the live CMS API (dataset 9n3s-kdb3). */
    private const CABG_ROW = [
        'facility_name' => 'SOUTHEAST HEALTH MEDICAL CENTER', 'facility_id' => '010001', 'state' => 'AL',
        'measure_name' => 'READM-30-CABG-HRRP', 'number_of_discharges' => '137', 'footnote' => '',
        'excess_readmission_ratio' => '0.9531', 'predicted_readmission_rate' => '10.3960',
        'expected_readmission_rate' => '10.9078', 'number_of_readmissions' => '13',
        'start_date' => '07/01/2021', 'end_date' => '06/30/2024',
    ];
    private const SUPPRESSED_ROW = [
        'facility_name' => 'SOUTHEAST HEALTH MEDICAL CENTER', 'facility_id' => '010001', 'state' => 'AL',
        'measure_name' => 'READM-30-HIP-KNEE-HRRP', 'number_of_discharges' => 'N/A', 'footnote' => '',
        'excess_readmission_ratio' => '0.9875', 'predicted_readmission_rate' => '4.5734',
        'expected_readmission_rate' => '4.6311', 'number_of_readmissions' => 'Too Few to Report',
        'start_date' => '07/01/2021', 'end_date' => '06/30/2024',
    ];

    private function config(): array
    {
        return ['dataset_id' => '9n3s-kdb3', 'base_url' => 'https://data.cms.gov/provider-data/api/1', 'page_size' => 1];
    }

    public function testParsesNumericRowAndConvertsDates(): void
    {
        $row = CmsHrrpImporter::parseRow(self::CABG_ROW);

        $this->assertSame(137, $row['number_of_discharges']);
        $this->assertSame(13, $row['number_of_readmissions']);
        $this->assertSame(0.9531, $row['excess_readmission_ratio']);
        $this->assertSame('2021-07-01', $row['period_start']);
        $this->assertSame('2024-06-30', $row['period_end']);
        $this->assertSame(null, $row['footnote']);
    }

    public function testSuppressedValuesBecomeNullNotZero(): void
    {
        $row = CmsHrrpImporter::parseRow(self::SUPPRESSED_ROW);

        $this->assertSame(null, $row['number_of_discharges']);
        $this->assertSame(null, $row['number_of_readmissions']);
        $this->assertSame(4.5734, $row['predicted_readmission_rate']);
    }

    public function testRejectsRowsMissingKeyFields(): void
    {
        $this->assertSame(null, CmsHrrpImporter::parseRow(['facility_id' => '', 'measure_name' => 'X']));
        $this->assertSame(null, CmsHrrpImporter::parseRow([...self::CABG_ROW, 'start_date' => 'not-a-date']));
    }

    public function testSyncPagesThroughAllRowsAndStoresThem(): void
    {
        $http = new FakeHttpClient([
            '/metastore/' => ['title' => 'Hospital Readmissions Reduction Program', 'modified' => '2026-01-26'],
            '/datastore/query/' => ['__pages' => [
                ['count' => 2, 'results' => [self::CABG_ROW]],
                ['count' => 2, 'results' => [self::SUPPRESSED_ROW]],
            ]],
        ]);
        $repo = new FakeExternalRepository();

        $result = (new CmsHrrpImporter($http, $repo, $this->config()))->sync();

        $this->assertTrue($result->success, 'sync should succeed: ' . $result->message);
        $this->assertSame(2, $result->rowCount);
        $this->assertSame(2, count($repo->hrrpRows));
        $this->assertSame('Hospital Readmissions Reduction Program', $result->datasetTitle);
        // Offsets advance by the page size so no page is skipped or repeated.
        $offsets = array_map(static fn (array $r): ?int => $r['body']['offset'] ?? null, array_slice($http->requests, 1));
        $this->assertSame([0, 1], $offsets);
    }

    public function testIncompleteDownloadLeavesExistingDataUntouched(): void
    {
        $http = new FakeHttpClient([
            '/metastore/' => ['title' => 'HRRP', 'modified' => '2026-01-26'],
            '/datastore/query/' => ['__pages' => [['count' => 5, 'results' => [self::CABG_ROW]], ['count' => 5, 'results' => []]]],
        ]);
        $repo = new FakeExternalRepository();
        $repo->hrrpRows = [['sentinel' => true]];

        $result = (new CmsHrrpImporter($http, $repo, $this->config()))->sync();

        $this->assertSame(false, $result->success);
        $this->assertSame([['sentinel' => true]], $repo->hrrpRows, 'existing rows must not be replaced');
    }

    public function testHttpFailureIsReportedNotThrown(): void
    {
        $http = new FakeHttpClient(['/metastore/' => new ExternalDataException('data.cms.gov returned HTTP 403.')]);
        $result = (new CmsHrrpImporter($http, new FakeExternalRepository(), $this->config()))->sync();

        $this->assertSame(false, $result->success);
        $this->assertTrue(str_contains((string) $result->message, '403'));
    }
}
