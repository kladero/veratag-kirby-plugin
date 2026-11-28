<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Infrastructure;

use VeraTag\Kirby\Bootstrap\GeneratedBuildConfig;
use VeraTag\Kirby\Bootstrap\PackageVersion;

final readonly class HttpClient
{
    public function request(string $method, string $path, string $apiKey, ?string $body = null, int $maximumBytes = 1048576): HttpResult
    {
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true) || !preg_match('~^/cms-integrations/[a-z0-9/-]+(?:\?version=[a-zA-Z0-9_.-]+)?$~D', $path)) {
            throw new PluginFailure('veratag_endpoint_invalid', 'Remote operation is not allowlisted.', 500);
        }
        if (trim($apiKey) === '') {
            throw new PluginFailure('veratag_key_missing', 'Pull Synchronization API key is not configured.');
        }
        $url = GeneratedBuildConfig::BACKEND_BASE_URL . $path;
        $handle = curl_init($url);
        if ($handle === false) {
            throw new PluginFailure('veratag_http_initialization_failed', 'Unable to initialize remote request.', 502);
        }
        $received = '';
        $headers = [
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json',
            'X-Cms-Plugin-Channel-Type: channel:type:cms:kirby',
            'X-Cms-Plugin-Version: ' . PackageVersion::VALUE,
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => static function ($resource, string $chunk) use (&$received, $maximumBytes): int {
                if (strlen($received) + strlen($chunk) > $maximumBytes) {
                    return 0;
                }
                $received .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if ($ok === false) {
            throw new PluginFailure('veratag_http_failed', 'Backend request failed: ' . ($error !== '' ? $error : 'response body limit exceeded'), 502);
        }
        return new HttpResult($status, $received);
    }
}
