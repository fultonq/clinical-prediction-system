<?php

declare(strict_types=1);

namespace App\ML\Engine;

use App\Contracts\InferenceEngineInterface;
use App\Contracts\LoggerInterface;
use App\ML\Exception\MlEngineException;
use JsonException;

final readonly class FastApiInferenceEngine implements InferenceEngineInterface
{
    public function __construct(
        private LoggerInterface $logger,
        private string $baseUrl,
        private int $timeoutSeconds = 15
    ) {}

    public function predictReadmission(array $features): array
    {
        $response = $this->postJson('/predict', ['record' => $features]);

        /** @var array<string, mixed> $prediction */
        $prediction = $response['prediction'] ?? [];
        if ($prediction === []) {
            throw new MlEngineException('FastAPI inference service returned an empty prediction.');
        }

        return $prediction;
    }

    public function predictBatch(array $batchFeatures): array
    {
        if ($batchFeatures === []) {
            return [];
        }

        $response = $this->postJson('/predict/batch', ['records' => array_values($batchFeatures)]);

        /** @var list<array<string, mixed>> $predictions */
        $predictions = $response['predictions'] ?? [];
        return $predictions;
    }

    public function isHealthy(): bool
    {
        $url = rtrim($this->baseUrl, '/') . '/health';
        $ch = curl_init($url);
        if ($ch === false) {
            return false;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $status !== 200) {
            return false;
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) && ($decoded['status'] ?? '') === 'ok';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postJson(string $endpoint, array $payload): array
    {
        $url = rtrim($this->baseUrl, '/') . $endpoint;
        $started = microtime(true);

        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $e) {
            throw new MlEngineException('Failed to serialize FastAPI request JSON.', 1, '', 0.0, $e);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new MlEngineException('Failed to initialize cURL session for FastAPI inference.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $durationMs = (microtime(true) - $started) * 1000;

        if (!is_string($raw)) {
            $this->logger->error('FastAPI inference transport error.', ['error' => $curlErr, 'url' => $url]);
            throw new MlEngineException("FastAPI transport error: {$curlErr}", 1, $curlErr, $durationMs);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new MlEngineException(
                "FastAPI inference returned HTTP {$httpCode}.",
                $httpCode,
                $raw,
                $durationMs
            );
        }

        try {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            return $decoded;
        } catch (JsonException $e) {
            throw new MlEngineException('Malformed JSON response from FastAPI inference service.', 1, $raw, $durationMs, $e);
        }
    }
}
