<?php
// src/Domain/DTO/PredictionRequestDTO.php
declare(strict_types=1);

namespace App\Domain\DTO;

use App\Domain\Exception\ClinicalValidationException;

final readonly class PredictionRequestDTO
{
    private const ALLOWED_GENDERS = ['M', 'F', 'OTHER', 'UNKNOWN'];
    private const ALLOWED_ADMISSION_TYPES = ['EMERGENCY', 'URGENT', 'ELECTIVE', 'TRAUMA'];
    private const ALLOWED_DISPOSITIONS = ['HOME', 'HOME_HEALTH', 'SNF', 'REHAB', 'AMA', 'EXPIRED'];

    /**
     * @param list<string> $icd10Codes
     */
    public function __construct(
        public string $patientId,
        public int $age,
        public string $gender,
        public string $admitDate,
        public string $dischargeDate,
        public int $lengthOfStayDays,
        public string $admissionType,
        public string $dischargeDisposition,
        public int $priorAdmissions12m,
        public int $emergencyVisits6m,
        public float $charlsonComorbidityIndex,
        public array $icd10Codes,
        public string $zip3Prefix = '000',
        public ?string $externalEncounterId = null
    ) {}

    /**
     * Validates and normalizes raw HTTP/CLI payloads into an immutable clinical request DTO.
     *
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input): self
    {
        $errors = [];

        $patientId = trim((string) ($input['patient_id'] ?? ''));
        if ($patientId === '' || preg_match('/^[A-Za-z0-9\-_]{3,64}$/', $patientId) !== 1) {
            $errors['patient_id'] = 'Patient ID must be 3–64 alphanumeric, hyphen, or underscore characters.';
        }

        $age = filter_var($input['age'] ?? null, FILTER_VALIDATE_INT);
        if ($age === false || $age < 0 || $age > 120) {
            $errors['age'] = 'Age must be an integer between 0 and 120.';
            $age = 0;
        }

        $gender = strtoupper(trim((string) ($input['gender'] ?? 'UNKNOWN')));
        if (!in_array($gender, self::ALLOWED_GENDERS, true)) {
            $errors['gender'] = 'Gender must be one of: ' . implode(', ', self::ALLOWED_GENDERS);
        }

        $los = filter_var($input['length_of_stay_days'] ?? 1, FILTER_VALIDATE_INT);
        if ($los === false || $los < 0 || $los > 365) {
            $errors['length_of_stay_days'] = 'Length of stay must be between 0 and 365 days.';
            $los = 1;
        }

        $dischargeDate = trim((string) ($input['discharge_date'] ?? date('Y-m-d')));
        $admitDate     = trim((string) ($input['admit_date'] ?? date('Y-m-d', strtotime("-{$los} days"))));

        if (strtotime($admitDate) === false || strtotime($dischargeDate) === false) {
            $errors['dates'] = 'Admit date and discharge date must be valid YYYY-MM-DD dates.';
        } elseif (strtotime($dischargeDate) < strtotime($admitDate)) {
            $errors['discharge_date'] = 'Discharge date cannot precede admit date.';
        }

        $admissionType = strtoupper(trim((string) ($input['admission_type'] ?? 'EMERGENCY')));
        if (!in_array($admissionType, self::ALLOWED_ADMISSION_TYPES, true)) {
            $errors['admission_type'] = 'Admission type must be one of: ' . implode(', ', self::ALLOWED_ADMISSION_TYPES);
        }

        $disposition = strtoupper(trim((string) ($input['discharge_disposition'] ?? 'HOME')));
        if (!in_array($disposition, self::ALLOWED_DISPOSITIONS, true)) {
            $errors['discharge_disposition'] = 'Discharge disposition must be one of: ' . implode(', ', self::ALLOWED_DISPOSITIONS);
        }

        $priorAdmissions = filter_var($input['prior_admissions_count'] ?? ($input['prior_admissions_12m'] ?? 0), FILTER_VALIDATE_INT);
        if ($priorAdmissions === false || $priorAdmissions < 0 || $priorAdmissions > 50) {
            $errors['prior_admissions_count'] = 'Prior admissions count must be between 0 and 50.';
            $priorAdmissions = 0;
        }

        $edVisits = filter_var($input['emergency_visits_count'] ?? ($input['emergency_visits_6m'] ?? 0), FILTER_VALIDATE_INT);
        if ($edVisits === false || $edVisits < 0 || $edVisits > 50) {
            $errors['emergency_visits_count'] = 'Emergency visits count must be between 0 and 50.';
            $edVisits = 0;
        }

        $charlson = filter_var($input['charlson_comorbidity_index'] ?? 0.0, FILTER_VALIDATE_FLOAT);
        if ($charlson === false || $charlson < 0.0 || $charlson > 35.0) {
            $errors['charlson_comorbidity_index'] = 'Charlson Comorbidity Index must be between 0.0 and 35.0.';
            $charlson = 0.0;
        }

        $rawCodes = $input['icd10_codes'] ?? ($input['primary_icd10'] ?? ['I50.9']);
        if (is_string($rawCodes)) {
            $rawCodes = array_map('trim', explode(',', $rawCodes));
        }

        $normalizedCodes = [];
        if (is_array($rawCodes)) {
            foreach ($rawCodes as $code) {
                $clean = strtoupper(trim((string) $code));
                if ($clean === '') {
                    continue;
                }
                if (preg_match('/^[A-TV-Z][0-9][0-9AB](?:\.[0-9A-TV-Z]{1,4})?$/', $clean) !== 1) {
                    $errors['icd10_codes'] = "Invalid ICD-10 diagnosis code format: [{$clean}].";
                    break;
                }
                $normalizedCodes[] = $clean;
            }
        }

        $normalizedCodes = array_values(array_unique($normalizedCodes));
        if ($normalizedCodes === [] && !isset($errors['icd10_codes'])) {
            $errors['icd10_codes'] = 'At least one valid ICD-10 diagnosis code is required.';
        }

        $zip3 = preg_replace('/[^0-9]/', '', (string) ($input['zip3_prefix'] ?? '000'));
        $zip3 = str_pad(substr($zip3, 0, 3), 3, '0', STR_PAD_LEFT);

        if ($errors !== []) {
            throw new ClinicalValidationException('Clinical admission payload validation failed.', $errors);
        }

        return new self(
            patientId: $patientId,
            age: (int) $age,
            gender: $gender,
            admitDate: $admitDate,
            dischargeDate: $dischargeDate,
            lengthOfStayDays: (int) $los,
            admissionType: $admissionType,
            dischargeDisposition: $disposition,
            priorAdmissions12m: (int) $priorAdmissions,
            emergencyVisits6m: (int) $edVisits,
            charlsonComorbidityIndex: round((float) $charlson, 2),
            icd10Codes: $normalizedCodes,
            zip3Prefix: $zip3,
            externalEncounterId: isset($input['external_encounter_id']) ? trim((string) $input['external_encounter_id']) : null
        );
    }

    /**
     * Converts validated clinical attributes into the feature dictionary expected by Python.
     *
     * @return array<string, mixed>
     */
    public function toModelFeatureArray(int $historicalAdmissionCount = 0): array
    {
        $effectivePriorAdmissions = max($this->priorAdmissions12m, $historicalAdmissionCount);

        return [
            'patient_id'                 => $this->patientId,
            'age'                        => $this->age,
            'gender'                     => $this->gender,
            'length_of_stay_days'        => $this->lengthOfStayDays,
            'admission_type'             => $this->admissionType,
            'discharge_disposition'      => $this->dischargeDisposition,
            'prior_admissions_count'     => $effectivePriorAdmissions,
            'emergency_visits_count'     => $this->emergencyVisits6m,
            'charlson_comorbidity_index' => $this->charlsonComorbidityIndex,
            'primary_icd10'              => $this->icd10Codes[0],
            'icd10_codes'                => $this->icd10Codes,
            'diagnosis_count'            => count($this->icd10Codes),
        ];
    }
}
