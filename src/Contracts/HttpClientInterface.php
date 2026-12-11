<?php

declare(strict_types=1);

namespace App\Contracts;

interface HttpClientInterface
{
    /**
     * Performs an HTTPS request and returns the decoded JSON body.
     *
     * @param array<string, scalar> $query
     * @param array<string, mixed>|null $jsonBody When set, the request is sent as POST with a JSON body.
     * @return array<mixed>
     *
     * @throws \App\External\ExternalDataException on policy, transport, HTTP-status or decoding failures.
     */
    public function getJson(string $url, array $query = [], ?array $jsonBody = null): array;
}
