<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\External\Importer\CdcPlacesImporter;

final class CdcPlacesImporterTest
{
    use AssertsTrait;

    /** Shape captured from the live CDC PLACES API (dataset swc5-untb). */
    private static function row(string $measure, string $year, string $location, string $value, string $pop = '13230'): array
    {
        return [
            'year' => $year, 'measureid' => $measure, 'short_question_text' => 'Diabetes', 'locationid' => $location,
            'stateabbr' => 'FL', 'locationname' => 'Brevard', 'data_value' => $value,
            'low_confidence_limit' => '11.3', 'high_confidence_limit' => '15.0', 'totalpop18plus' => $pop,
        ];
    }

    private function config(): array
    {
        return [
            'dataset_id' => 'swc5-untb', 'base_url' => 'https://data.cdc.gov', 'page_size' => 100,
            'measures' => ['DIABETES', 'COPD'],
        ];
    }

    public function testKeepsOnlyLatestYearPerMeasure(): void
    {
        $rows = CdcPlacesImporter::selectLatestYearPerMeasure([
            self::row('DIABETES', '2022', '12001', '12.0'),
            self::row('DIABETES', '2023', '12001', '13.1'),
            self::row('COPD', '2022', '12001', '6.0'),
        ]);

        $byKey = [];
        foreach ($rows as $r) {
            $byKey[$r['measure_id']] = $r['data_year'];
        }
        $this->assertSame(['DIABETES' => 2023, 'COPD' => 2022], $byKey);
        $this->assertSame(2, count($rows));
    }

    public function testDuplicateSourceRowsCollapse(): void
    {
        $rows = CdcPlacesImporter::selectLatestYearPerMeasure([
            self::row('DIABETES', '2023', '12001', '13.1'),
            self::row('DIABETES', '2023', '12001', '13.1'),
        ]);
        $this->assertSame(1, count($rows));
    }

    public function testParsesNumbersAndSuppressedValues(): void
    {
        $row = CdcPlacesImporter::parseRow(self::row('DIABETES', '2023', '12001', '', ''));
        $this->assertSame(null, $row['value_pct']);
        $this->assertSame(null, $row['adult_population']);

        $row = CdcPlacesImporter::parseRow(self::row('DIABETES', '2023', '12001', '13.1'));
        $this->assertSame(13.1, $row['value_pct']);
        $this->assertSame(13230, $row['adult_population']);
        $this->assertSame('FL', $row['state_abbr']);
    }

    public function testSyncSendsCuratedFilterAndExplicitColumns(): void
    {
        $http = new FakeHttpClient([
            '/api/views/' => ['name' => 'PLACES: County Data', 'rowsUpdatedAt' => 1764844506],
            '/resource/' => [self::row('DIABETES', '2023', '12001', '13.1')],
        ]);
        $repo = new FakeExternalRepository();

        $result = (new CdcPlacesImporter($http, $repo, $this->config()))->sync();

        $this->assertTrue($result->success, (string) $result->message);
        $this->assertSame(1, count($repo->placesRows));
        $query = $http->requests[1]['query'];
        $this->assertTrue(str_contains($query['$where'], "datavaluetypeid='CrdPrv'"), 'must filter to crude prevalence');
        $this->assertTrue(str_contains($query['$where'], "'DIABETES','COPD'"), 'must use curated measure list');
        $this->assertTrue(!str_contains($query['$select'], ':@'), 'explicit columns, no computed regions');
        $this->assertSame('year,measureid,locationid', $query['$order']);
        $this->assertSame('PLACES: County Data', $result->datasetTitle);
    }

    public function testEmptyResponseLeavesExistingDataUntouched(): void
    {
        $http = new FakeHttpClient(['/api/views/' => ['name' => 'x'], '/resource/' => []]);
        $repo = new FakeExternalRepository();
        $repo->placesRows = [['sentinel' => true]];

        $result = (new CdcPlacesImporter($http, $repo, $this->config()))->sync();

        $this->assertSame(false, $result->success);
        $this->assertSame([['sentinel' => true]], $repo->placesRows);
    }
}
