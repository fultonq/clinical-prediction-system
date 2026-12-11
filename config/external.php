<?php
// config/external.php
declare(strict_types=1);

use App\Config\EnvLoader;

/*
 * Public, aggregate, de-identified reference datasets. Used for benchmarking and context only;
 * never as model training data. Network access happens only in `bin/console.php external:sync`.
 * Dataset IDs are revised by the publishers with each release, so they are configurable.
 */
return [
    'enabled'         => filter_var(EnvLoader::get('EXTERNAL_DATA_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'timeout_seconds' => (int) EnvLoader::get('EXTERNAL_HTTP_TIMEOUT', 60),
    'stale_after_days' => (int) EnvLoader::get('EXTERNAL_STALE_AFTER_DAYS', 120),
    // HTTPS only, exact host match. Anything else is refused before a request is made.
    'allowed_hosts'   => ['data.cms.gov', 'data.cdc.gov'],

    'cms_hrrp' => [
        'dataset_id'  => EnvLoader::get('CMS_HRRP_DATASET_ID', '9n3s-kdb3'),
        'base_url'    => 'https://data.cms.gov/provider-data/api/1',
        'page_size'   => 500, // API hard cap is 1000
        'citation'    => 'Centers for Medicare & Medicaid Services (HHS). Hospital Readmissions Reduction Program, data.cms.gov.',
    ],

    'cdc_places' => [
        'dataset_id'  => EnvLoader::get('CDC_PLACES_DATASET_ID', 'swc5-untb'),
        'base_url'    => 'https://data.cdc.gov',
        'page_size'   => 5000,
        // Curated, readmission-relevant chronic-condition and access measures (crude prevalence, adults).
        'measures'    => ['DIABETES', 'COPD', 'CHD', 'STROKE', 'BPHIGH', 'OBESITY', 'CSMOKING', 'DEPRESSION', 'CASTHMA', 'ACCESS2'],
        'citation'    => 'Centers for Disease Control and Prevention. PLACES: Local Data for Better Health, County Data, data.cdc.gov.',
    ],

    // Internal ICD-10 category -> HRRP measure. HRRP covers only these conditions.
    'icd10_to_hrrp' => [
        'I50' => ['measure' => 'READM-30-HF-HRRP',   'label' => 'Heart failure'],
        'I21' => ['measure' => 'READM-30-AMI-HRRP',  'label' => 'Acute myocardial infarction'],
        'J44' => ['measure' => 'READM-30-COPD-HRRP', 'label' => 'COPD'],
        'J18' => ['measure' => 'READM-30-PN-HRRP',   'label' => 'Pneumonia'],
    ],
];
