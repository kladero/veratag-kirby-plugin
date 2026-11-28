<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Bootstrap;

use Kirby\Cms\App;
use Kirby\Http\Response;
use VeraTag\Kirby\Infrastructure\JsonBoundary;
use VeraTag\Kirby\Infrastructure\PluginFailure;

final readonly class RouteBoundary
{
    public static function admin(App $kirby, ServiceContainer $services, string $path, string $method): Response
    {
        try {
            $user = $kirby->user();
            if ($user === null) {
                throw new PluginFailure('veratag_admin_unauthenticated', 'Administrator sign-in required.', 401);
            }
            if (!$user->isAdmin()) {
                throw new PluginFailure('veratag_admin_forbidden', 'Kirby administrator permission required.', 403);
            }
            if ($method !== 'GET' && $kirby->csrf(self::header('HTTP_X_CSRF')) !== true) {
                throw new PluginFailure('veratag_admin_csrf_invalid', 'Invalid Kirby session security token.', 403);
            }
            $body = file_get_contents('php://input');
            if ($body === false) {
                throw new PluginFailure('veratag_request_unreadable', 'Cannot read admin request body.');
            }
            $result = $services->admin->dispatch($method, $path, $body, $kirby->url('index') ?? throw new \RuntimeException('Kirby index URL is not configured.'), $_GET);
            return self::json($result);
        } catch (PluginFailure $error) {
            return self::error($error);
        }
    }

    public static function push(ServiceContainer $services): Response
    {
        try {
            $body = file_get_contents('php://input');
            if ($body === false) {
                throw new PluginFailure('veratag_push_api_invalid_payload', 'Cannot read push payload.', 400);
            }
            $authorization = self::header('HTTP_AUTHORIZATION');
            return self::json($services->push->receive($authorization, $body));
        } catch (PluginFailure $error) {
            return self::error($error);
        }
    }

    public static function verification(ServiceContainer $services, string $token): Response
    {
        $configured = $services->settings->string('verificationToken');
        if ($configured === null || $configured === '' || !hash_equals($configured, $token)) {
            return new Response('', 'text/plain; charset=utf-8', 404);
        }
        return new Response($configured, 'text/plain; charset=utf-8', 200, ['X-Content-Type-Options' => 'nosniff']);
    }

    public static function script(ServiceContainer $services, string $filename): Response
    {
        try {
            return new Response($services->renderers->read($filename), 'application/javascript; charset=utf-8', 200, [
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=300',
            ]);
        } catch (PluginFailure $error) {
            return self::error($error);
        }
    }

    public static function adminHtml(App $kirby, string $page): Response
    {
        try {
            $user = $kirby->user();
            if ($user === null || !$user->isAdmin()) {
                throw new PluginFailure('veratag_admin_forbidden', 'Kirby administrator permission required.', 403);
            }
            if (!in_array($page, ['general','disclosures','synchronization','settings'], true)) {
                throw new PluginFailure('veratag_page_invalid', 'Unknown admin page.', 404);
            }
            $base = rtrim($kirby->url('index') ?? throw new \RuntimeException('Kirby index URL is not configured.'), '/');
            $assetRoot = $base . '/media/plugins/kladero/veratag/';
            $apiSlug = $kirby->option('api.slug', 'api');
            if (!is_string($apiSlug) || !preg_match('~^[a-z][a-z0-9/-]*$~D', $apiSlug)) {
                throw new PluginFailure('veratag_api_slug_invalid', 'Kirby API slug is invalid.', 500);
            }
            $config = [
                'currentPage' => $page,'hostDisplayName' => 'Kirby','hostArtifactKind' => 'plugin',
                'currentUserDisplayName' => $user->nameOrEmail()->toString(),'userLanguage' => $user->language(),
                'restApiBaseUrl' => $base . '/' . trim($apiSlug, '/') . '/veratag/v1/',
                'authHeaders' => ['X-CSRF' => $kirby->csrf()],
                'assetBaseUrl' => $assetRoot,
                'iconsBaseUrl' => $assetRoot . 'icons/',
                'channelDashboardUrl' => '',
                // Links stay inside the framed screen; the Panel view follows them to its own Settings tab.
                'settingsPageUrl' => $base . '/veratag/admin/settings',
                'wordmarkUrl' => $assetRoot . 'logos/veratag/vera-tag-wordmark.svg',
                'statusIcons' => [
                    'success' => $assetRoot . 'icons/l/circle-check-big.svg',
                    'failure' => $assetRoot . 'icons/l/circle-x.svg',
                ],
                'formIcons' => [
                    'selectChevron' => $assetRoot . 'icons/l/chevron-down.svg',
                    'server' => $assetRoot . 'icons/l/server.svg',
                    'userRound' => $assetRoot . 'icons/l/user-round.svg',
                ],
            ];
            $configJson = json_encode($config, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
            $css = htmlspecialchars($assetRoot . 'admin/veratag-admin-ui.css', ENT_QUOTES, 'UTF-8');
            $js = htmlspecialchars($assetRoot . 'admin/veratag-admin-ui.js', ENT_QUOTES, 'UTF-8');
            $html = '<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>vera[tag]</title><link rel="stylesheet" href="' . $css . '"></head><body><div id="veratag-admin-root"></div><script>window.veratagAdminConfig=' . $configJson . ';</script><script type="module" src="' . $js . '"></script></body></html>';
            return new Response($html, 'text/html; charset=utf-8', 200, [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "frame-ancestors 'self'",
            ]);
        } catch (PluginFailure $error) {
            return self::error($error);
        }
    }

    private static function header(string $key): string
    {
        $value = $_SERVER[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private static function json(array $value): Response
    {
        return new Response(JsonBoundary::encode($value), 'application/json; charset=utf-8', 200, [
            'Cache-Control' => 'private, no-store','X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function error(PluginFailure $failure): Response
    {
        return new Response(JsonBoundary::encode(['code' => $failure->errorCode,'message' => $failure->getMessage()]), 'application/json; charset=utf-8', $failure->httpStatus, [
            'Cache-Control' => 'no-store','X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
