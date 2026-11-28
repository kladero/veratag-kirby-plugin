<?php

declare(strict_types=1);

use Kirby\Cms\App;
use VeraTag\Kirby\Bootstrap\PackageVersion;
use VeraTag\Kirby\Bootstrap\RouteBoundary;
use VeraTag\Kirby\Bootstrap\ServiceContainer;
use VeraTag\Kirby\Infrastructure\PluginFailure;

$serviceFactory = static function (App $kirby): ServiceContainer {
    return new ServiceContainer($kirby->root('storage') ?? throw new \RuntimeException('Kirby storage root is not configured.'));
};

$adminEndpoints = [
    'GET' => ['settings','verification-file','pull-synchronization/status','raw-disclosures','content-overview','content-overview/page-urls','render-script-sync/status','push-api','push-api/recent'],
    'POST' => ['settings','host-setup','verification-file','pull-synchronization/run','render-script-sync/pull','unregister-from-channel'],
    'PUT' => ['push-api','visitor-disclosure-language-settings'],
    'PATCH' => ['push-api/enabled'],
    'DELETE' => ['verification-file','push-api'],
];
$adminRoutes = [];
foreach ($adminEndpoints as $method => $paths) {
    foreach ($paths as $path) {
        $adminRoutes[] = [
            'pattern' => 'veratag/v1/' . $path,
            'method' => $method,
            'action' => function () use ($serviceFactory, $path, $method): \Kirby\Http\Response {
                $kirby = kirby();
                return RouteBoundary::admin($kirby, $serviceFactory($kirby), $path, $method);
            },
        ];
    }
}

App::plugin('kladero/veratag', [
    'version' => PackageVersion::VALUE,
    'api' => ['routes' => $adminRoutes],
    'routes' => [
        [
            'pattern' => '.well-known/veratag-verify-(:any).txt',
            'method' => 'GET',
            'action' => function (string $token) use ($serviceFactory): \Kirby\Http\Response {
                $kirby = kirby();
                return RouteBoundary::verification($serviceFactory($kirby), $token);
            },
        ],
        [
            'pattern' => 'veratag/v1/push-api/receive',
            'method' => 'POST',
            'action' => function () use ($serviceFactory): \Kirby\Http\Response {
                $kirby = kirby();
                return RouteBoundary::push($serviceFactory($kirby));
            },
        ],
        [
            'pattern' => 'veratag/render-scripts/(:any)',
            'method' => 'GET',
            'action' => function (string $file) use ($serviceFactory): \Kirby\Http\Response {
                $kirby = kirby();
                return RouteBoundary::script($serviceFactory($kirby), $file);
            },
        ],
        [
            'pattern' => 'veratag/admin/(:any)',
            'method' => 'GET',
            'action' => function (string $page): \Kirby\Http\Response {
                return RouteBoundary::adminHtml(kirby(), $page);
            },
        ],
    ],
    'areas' => [
        'veratag' => function (App $kirby): array {
            if ($kirby->user() === null || !$kirby->user()->isAdmin()) {
                return ['label' => 'vera[tag]','icon' => 'veratag-mark','menu' => false,'views' => []];
            }
            $views = [];
            $frameBaseUrl = rtrim($kirby->url('index') ?? throw new \RuntimeException('Kirby index URL is not configured.'), '/')
                . '/veratag/admin/';
            $screen = static fn (string $page): array =>
                ['component' => 'veratag-panel-shell','title' => 'vera[tag]','props' => ['page' => $page,'frameBaseUrl' => $frameBaseUrl]];
            foreach (['general','disclosures','synchronization','settings'] as $page) {
                $views[] = [
                    'pattern' => 'veratag/' . $page,
                    'action' => fn (): array => $screen($page),
                ];
            }
            $views[] = ['pattern' => 'veratag','action' => fn (): array => $screen('general')];
            return ['label' => 'vera[tag]','icon' => 'veratag-mark','menu' => true,'link' => 'veratag/general','views' => $views];
        },
    ],
    'hooks' => [
        'page.render:after' => function (string $contentType, array $data, string $html, \Kirby\Cms\Page $page) use ($serviceFactory): string {
            if (!in_array($contentType, ['html','text/html'], true)) {
                return $html;
            }
            $kirby = kirby();
            $services = $serviceFactory($kirby);
            $currentLanguage = $kirby->currentLanguage();
            $defaultLanguage = $kirby->defaultLanguage();
            $language = $currentLanguage?->code() ?? $defaultLanguage?->code();
            if ($language === null || $language === '') {
                $languageSettings = $services->settings->value('visitorLanguage');
                if (!$languageSettings instanceof \stdClass || !is_string($languageSettings->fallbackLanguageBcp47 ?? null)) {
                    return $html;
                }
                $language = $languageSettings->fallbackLanguageBcp47;
            }
            $accept = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
            return $services->frontend->inject($html, $page->url(), $kirby->url('index') ?? throw new \RuntimeException('Kirby index URL is not configured.'), $language, is_string($accept) ? $accept : '');
        },
    ],
]);
