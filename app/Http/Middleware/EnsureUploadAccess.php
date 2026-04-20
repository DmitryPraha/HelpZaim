<?php

namespace App\Http\Middleware;

use App\Models\Upload;
use App\Services\SecurityAuditService;
use App\Services\UploadAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUploadAccess
{
    public function __construct(
        private readonly UploadAccessService $access,
        private readonly SecurityAuditService $audit,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $uuid = $request->route('uuid');

        if (! is_string($uuid) || $uuid === '') {
            return $next($request);
        }

        $upload = Upload::query()
            ->select(['id', 'uuid', 'access_token_hash', 'access_token_issued_at'])
            ->where('uuid', $uuid)
            ->first();

        if (! $upload) {
            abort(Response::HTTP_NOT_FOUND);
        }

        if (! is_string($upload->access_token_hash) || $upload->access_token_hash === '') {
            $this->access->forget($request, $uuid);
            $this->audit->record('upload_access', 'forbidden', $request, $upload, [
                'reason' => 'missing_access_token_hash',
            ]);
            abort(Response::HTTP_FORBIDDEN);
        }

        $token = $this->access->currentToken($request, $uuid);

        if (! $this->access->verify($upload, $token)) {
            $sessionToken = $request->session()->get($this->access->sessionKey($uuid));
            $sessionToken = is_string($sessionToken) && $sessionToken !== '' ? $sessionToken : null;

            if ($this->access->verify($upload, $sessionToken)) {
                $this->access->remember($request, $uuid, $sessionToken);

                return $next($request);
            }

            $this->access->forget($request, $uuid);
            $this->audit->record('upload_access', 'forbidden', $request, $upload, [
                'reason' => 'missing_or_invalid_token',
            ]);
            abort(Response::HTTP_FORBIDDEN);
        }

        $this->access->remember($request, $uuid, $token);

        return $next($request);
    }
}
