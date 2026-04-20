<?php

namespace App\Services;

use App\Models\SecurityAuditEvent;
use App\Models\Upload;
use Illuminate\Http\Request;

class SecurityAuditService
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $action,
        string $outcome,
        Request $request,
        ?Upload $upload = null,
        array $context = [],
    ): void {
        SecurityAuditEvent::query()->create([
            'upload_id' => $upload?->id,
            'action' => $action,
            'outcome' => $outcome,
            'route_name' => $request->route()?->getName(),
            'http_method' => $request->method(),
            'ip_address' => $this->stringOrNull($request->ip()),
            'user_agent_hash' => $this->hashOrNull($request->userAgent()),
            'session_hash' => $this->hashOrNull($request->hasSession() ? $request->session()->getId() : null),
            'context' => $this->sanitizeContext($context),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function recordSystem(
        string $action,
        string $outcome,
        ?Upload $upload = null,
        array $context = [],
    ): void {
        SecurityAuditEvent::query()->create([
            'upload_id' => $upload?->id,
            'action' => $action,
            'outcome' => $outcome,
            'route_name' => 'system',
            'http_method' => 'SYSTEM',
            'ip_address' => null,
            'user_agent_hash' => null,
            'session_hash' => null,
            'context' => $this->sanitizeContext($context),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $sanitized = [];

        foreach ($context as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            if (in_array($key, ['access', 'signature', 'expires'], true)) {
                continue;
            }

            if (is_string($value)) {
                $trimmed = trim($value);

                if ($trimmed === '') {
                    continue;
                }

                $sanitized[$key] = mb_substr($trimmed, 0, 255);
                continue;
            }

            if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $sanitized[$key] = $value;
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeNestedArray($value);
            }
        }

        return $sanitized;
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return array<int|string, mixed>
     */
    private function sanitizeNestedArray(array $items): array
    {
        $result = [];

        foreach ($items as $key => $value) {
            if (is_string($value)) {
                $trimmed = trim($value);

                if ($trimmed === '') {
                    continue;
                }

                $result[$key] = mb_substr($trimmed, 0, 255);
                continue;
            }

            if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function hashOrNull(?string $value): ?string
    {
        $normalized = $this->stringOrNull($value);

        return $normalized !== null ? hash('sha256', $normalized) : null;
    }

    private function stringOrNull(?string $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
