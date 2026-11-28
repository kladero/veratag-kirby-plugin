<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Infrastructure;

final readonly class HttpResult
{
    public function __construct(public int $status, public string $body)
    {
        if ($status < 100 || $status > 599) {
            throw new PluginFailure('veratag_http_status_invalid', 'Backend returned an invalid HTTP status.', 502);
        }
    }

    public function requireSuccess(): string
    {
        if ($this->status < 200 || $this->status >= 300) {
            $description = 'HTTP ' . $this->status;
            $json = null;
            try {
                $json = JsonBoundary::decode($this->body);
            } catch (PluginFailure) {
                // Error response bodies are allowed to be plain text; this is the named conversion boundary.
                $description .= ': ' . substr(strip_tags($this->body), 0, 200);
            }
            if ($json instanceof \stdClass && property_exists($json, 'message') && is_string($json->message)) {
                $description .= ': ' . $json->message;
            }
            throw new PluginFailure('veratag_backend_unavailable', $description, 502);
        }
        return $this->body;
    }
}
