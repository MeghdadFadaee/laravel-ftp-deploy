<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureValidFtpDeployToken
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = config('services.ftp_deploy.api_token');

        if (! is_string($configuredToken) || $configuredToken === '') {
            return $this->forbidden('FTP deploy API token is not configured.');
        }

        $providedToken = $request->bearerToken() ?: $request->header('X-Ftp-Deploy-Token');

        if (! is_string($providedToken) || ! hash_equals($configuredToken, $providedToken)) {
            return $this->forbidden('Invalid FTP deploy API token.');
        }

        return $next($request);
    }

    private function forbidden(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
        ], 403);
    }
}
