<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class JavaRefundApiClient
{
    public function healthcheck(): bool
    {
        try {
            $response = $this->client((int) config('services.java_refund.health_timeout', 3))
                ->get('/internal/health');

            if (! $response->successful()) {
                return false;
            }

            return (($response->json('status')) === 'UP');
        } catch (\Throwable) {
            return false;
        }
    }

    public function createCase(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '') {
            throw new RuntimeException('Failed to resolve uploaded file path for Java API request');
        }

        $handle = $this->openReadableStream($realPath, 'uploaded file');

        try {
            $response = $this->client()
                ->attach('file', $handle, $file->getClientOriginalName())
                ->post('/cases');
        } finally {
            fclose($handle);
        }

        return $this->decodeJson($response);
    }

    public function extractFromPath(string $absolutePath, string $originalName, ?string $mimeType = null): array
    {
        $handle = $this->openReadableStream($absolutePath, 'local file');

        try {
            $response = $this->client()
                ->attach(
                    'file',
                    $handle,
                    $originalName,
                    is_string($mimeType) && $mimeType !== '' ? ['Content-Type' => $mimeType] : []
                )
                ->post('/internal/extraction');
        } finally {
            fclose($handle);
        }

        return $this->decodeJson($response);
    }

    public function analyzeFromPath(string $absolutePath, string $originalName, ?string $mimeType = null): array
    {
        $handle = $this->openReadableStream($absolutePath, 'local file');

        try {
            $response = $this->client()
                ->attach(
                    'file',
                    $handle,
                    $originalName,
                    is_string($mimeType) && $mimeType !== '' ? ['Content-Type' => $mimeType] : []
                )
                ->post('/internal/analysis');
        } finally {
            fclose($handle);
        }

        return $this->decodeJson($response);
    }

    /**
     * @param  list<array{path:string,original_name:string,mime:?string}>  $documents
     */
    public function analyzeBundleFromPaths(array $documents): array
    {
        $request = $this->client();
        $attached = 0;
        $handles = [];

        try {
            foreach ($documents as $document) {
                $path = (string) ($document['path'] ?? '');
                $originalName = (string) ($document['original_name'] ?? basename($path));
                $mimeType = is_string($document['mime'] ?? null) ? $document['mime'] : null;

                if ($path === '') {
                    continue;
                }

                $handle = $this->openReadableStream($path, 'local bundle file');
                $handles[] = $handle;

                $request = $request->attach(
                    $attached === 0 ? 'file' : 'files',
                    $handle,
                    $originalName,
                    is_string($mimeType) && $mimeType !== '' ? ['Content-Type' => $mimeType] : []
                );
                $attached++;
            }

            if ($attached === 0) {
                throw new RuntimeException('Bundle analysis requires at least one file');
            }

            $response = $request->post('/internal/analysis');
        } finally {
            foreach ($handles as $handle) {
                if (is_resource($handle)) {
                    fclose($handle);
                }
            }
        }

        return $this->decodeJson($response);
    }

    public function getCase(string $caseId): array
    {
        return $this->decodeJson($this->client()->get("/cases/{$caseId}"));
    }

    public function triggerAnalyze(string $caseId): array
    {
        return $this->decodeJson($this->client()->post("/cases/{$caseId}/analyze"));
    }

    public function getAnalysis(string $caseId): array
    {
        return $this->decodeJson($this->client()->get("/cases/{$caseId}/analysis"));
    }

    public function generateDocuments(
        string $caseId,
        bool $forceRegenerate = false,
        ?string $signerName = null,
        ?string $signaturePngBase64 = null,
        ?string $passportPhotoBase64 = null,
        ?string $contractCopyImageBase64 = null
    ): array {
        $payload = [
            'forceRegenerate' => $forceRegenerate,
            'signerName' => $signerName,
            'signaturePngBase64' => $signaturePngBase64,
            'passportPhotoBase64' => $passportPhotoBase64,
            'contractCopyImageBase64' => $contractCopyImageBase64,
        ];

        return $this->decodeJson($this->client()->post("/cases/{$caseId}/documents/generate", $payload));
    }

    public function listDocuments(string $caseId): array
    {
        return $this->decodeJson($this->client()->get("/cases/{$caseId}/documents"));
    }

    public function downloadDocument(string $caseId, int $documentId): Response
    {
        $response = $this->client()->get("/cases/{$caseId}/documents/{$documentId}/download");
        if (! $response->successful()) {
            throw new RuntimeException("Java refund API request failed ({$response->status()}): {$response->body()}");
        }

        return $response;
    }

    private function client(?int $timeout = null): PendingRequest
    {
        $baseUrl = rtrim((string) config('services.java_refund.base_url', ''), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('JAVA_REFUND_BASE_URL is not configured');
        }

        $request = Http::baseUrl($baseUrl)
            ->timeout($timeout ?? (int) config('services.java_refund.timeout', 30))
            ->acceptJson();

        $token = (string) config('services.java_refund.token');
        if ($token !== '') {
            $request = $request->withToken($token);
        }

        return $request;
    }

    private function decodeJson(Response $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException("Java refund API request failed ({$response->status()}): {$response->body()}");
        }

        $decoded = $response->json();
        if (! is_array($decoded)) {
            throw new RuntimeException('Java refund API returned unexpected payload');
        }

        return $decoded;
    }

    /**
     * @return resource
     */
    private function openReadableStream(string $path, string $label)
    {
        $handle = @fopen($path, 'rb');

        if (! is_resource($handle)) {
            throw new RuntimeException("Failed to open {$label} for Java API request: {$path}");
        }

        return $handle;
    }
}
