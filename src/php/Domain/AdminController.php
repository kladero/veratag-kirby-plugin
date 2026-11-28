<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Domain;

use PDO;
use VeraTag\Kirby\Bootstrap\GeneratedBuildConfig;
use VeraTag\Kirby\Infrastructure\Database;
use VeraTag\Kirby\Infrastructure\HttpClient;
use VeraTag\Kirby\Infrastructure\JsonBoundary;
use VeraTag\Kirby\Infrastructure\PluginFailure;
use VeraTag\Kirby\Infrastructure\PrivateStorage;
use VeraTag\Kirby\Infrastructure\SettingsRepository;
use VeraTag\Kirby\Infrastructure\SnapshotRepository;

final readonly class AdminController
{
    private const LANGUAGE_CODES = ['bg','hr','cs','da','nl','en','et','fi','fr','de','el','hu','ga','it','lv','lt','mt','pl','pt','ro','sk','sl','es','sv'];

    public function __construct(
        private Database $database,
        private SettingsRepository $settings,
        private SnapshotRepository $snapshots,
        private PullService $pull,
        private RendererService $renderers,
        private PushService $push,
        private HttpClient $backend,
        private PrivateStorage $storage
    ) {
    }

    public function dispatch(string $method, string $path, string $requestBody, string $siteUrl, array $query): array
    {
        if (!preg_match('~^[a-z0-9/-]+$~D', $path)) {
            throw new PluginFailure('veratag_admin_route_invalid', 'Admin API path is invalid.', 404);
        }
        return match ($method . ' ' . $path) {
            'GET settings' => $this->settings($siteUrl),
            'POST settings' => $this->updateSettings($requestBody, $siteUrl),
            'POST host-setup' => $this->refreshSetup(),
            'GET verification-file' => $this->verificationState($siteUrl),
            'POST verification-file' => $this->configureVerification($requestBody, $siteUrl),
            'DELETE verification-file' => $this->removeVerification($siteUrl),
            'GET pull-synchronization/status' => $this->pull->summary(),
            'POST pull-synchronization/run' => $this->pull->run(),
            'GET raw-disclosures' => $this->raw(),
            'GET content-overview' => $this->contentOverview($query),
            'GET content-overview/page-urls' => $this->pageUrls(),
            'GET render-script-sync/status' => $this->renderers->status(),
            'POST render-script-sync/pull' => $this->renderers->reconcile(),
            'GET push-api' => $this->pushStatus($siteUrl),
            'PUT push-api' => $this->configurePush($siteUrl),
            'PATCH push-api/enabled' => $this->enablePush($requestBody, $siteUrl),
            'DELETE push-api' => $this->deletePush($siteUrl),
            'GET push-api/recent' => $this->push->logs($this->integerQuery($query, 'pageNumber', 1), $this->integerQuery($query, 'pageSize', 5)),
            'PUT visitor-disclosure-language-settings' => $this->updateLanguage($requestBody),
            'POST unregister-from-channel' => $this->unregister(),
            default => throw new PluginFailure('veratag_admin_route_missing', 'Unknown admin operation.', 404),
        };
    }

    private function settings(string $siteUrl): array
    {
        $channel = $this->settings->value('channelDetails');
        if ($channel !== null && !$channel instanceof \stdClass) {
            throw new PluginFailure('veratag_setting_corrupt', 'Invalid stored channel.', 500);
        }
        $language = $this->settings->value('visitorLanguage');
        if ($language !== null && !$language instanceof \stdClass) {
            throw new PluginFailure('veratag_setting_corrupt', 'Invalid language setting.', 500);
        }
        $status = $this->pull->summary();
        $dashboard = GeneratedBuildConfig::DASHBOARD_BASE_URL;
        $dashboardPath = $channel instanceof \stdClass && ($channel->paths ?? null) instanceof \stdClass ? ($channel->paths->channelDashboardPath ?? null) : null;
        $channelUrl = is_string($dashboardPath) && trim($dashboardPath) !== '' ? rtrim($dashboard, '/') . '/' . ltrim($dashboardPath, '/') : '';
        $result = [
            'apiKey' => $this->settings->string('apiKey') ?? '',
            'channelDashboardUrl' => $channelUrl,
            'channelDisplayName' => $channel instanceof \stdClass && is_string($channel->displayName ?? null) ? $channel->displayName : '',
            'channelVisitorDisclosureLanguageSettings' => $language ?? ['preferredMode' => '','fallbackLanguageBcp47' => '','hasBeenSynced' => false],
            'compatibility' => $this->compatibility(),
            'hasConnectedSuccessfullyAtLeastOnce' => $this->settings->boolean('hasConnectedSuccessfullyAtLeastOnce') ?? false,
            'hostSetup' => $this->hostSetup(),
            'lastPullSynchronizationStatus' => $status['lastPullSynchronizationStatus'],
            'veratagDashboardBaseUrl' => $dashboard,
        ];
        return $result;
    }

    private function updateSettings(string $raw, string $siteUrl): array
    {
        $input = JsonBoundary::object(JsonBoundary::decode($raw), 'Settings update');
        if (property_exists($input, 'apiKey')) {
            if (!is_string($input->apiKey)) {
                throw new PluginFailure('veratag_key_invalid', 'API key must be a string.');
            }
            $old = $this->settings->string('apiKey') ?? '';
            $new = trim($input->apiKey);
            if ($old !== $new) {
                $this->settings->put('apiKey', $new);
                $this->settings->remove('lastPullStatus');
                $this->settings->put('nextPullAt', gmdate('c'));
                // A cleared key must not erase disclosures, token, or site options.
                if ($new !== '') {
                    $this->pull->run();
                }
            }
        }
        return $this->settings($siteUrl);
    }

    private function verificationState(string $siteUrl): array
    {
        $token = $this->settings->string('verificationToken') ?? '';
        return ['verificationFile' => ['exists' => $token !== '','token' => $token,'url' => $token === '' ? '' : rtrim($siteUrl, '/') . '/.well-known/veratag-verify-' . $token . '.txt']];
    }

    private function configureVerification(string $raw, string $siteUrl): array
    {
        $input = JsonBoundary::object(JsonBoundary::decode($raw), 'Verification request');
        $token = trim(JsonBoundary::string($input, 'verificationFileToken'));
        if (preg_match('/^[a-zA-Z0-9_-]+$/D', $token) !== 1) {
            throw new PluginFailure('veratag_verification_invalid', 'Verification token may only contain letters, numbers, underscores and hyphens.');
        }
        $old = $this->settings->string('verificationToken');
        if ($old !== null && $old !== '' && $old !== $token) {
            throw new PluginFailure('veratag_verification_exists', 'Remove the current verification token before replacing it.', 409);
        }
        $this->settings->put('verificationToken', $token);
        return $this->verificationState($siteUrl);
    }

    private function removeVerification(string $siteUrl): array
    {
        $this->settings->remove('verificationToken');
        return $this->verificationState($siteUrl);
    }

    private function raw(): array
    {
        $result = $this->snapshots->raw();
        $stored = $this->settings->value('channelDetails');
        if ($stored !== null && !$stored instanceof \stdClass) {
            throw new PluginFailure('veratag_setting_corrupt', 'Invalid channel details.', 500);
        }
        $paths = $stored instanceof \stdClass ? ($stored->paths ?? null) : null;
        if ($paths !== null && !$paths instanceof \stdClass) {
            throw new PluginFailure('veratag_setting_corrupt', 'Invalid channel paths.', 500);
        }
        $values = [];
        foreach (['channelDashboardPath','channelDisclosureConfigurationsPath','channelDisclosureTextTemplatesPath','channelDisclosurePlacementsPath','channelContentManagementPath','channelSettingsPath'] as $key) {
            $value = $paths instanceof \stdClass ? ($paths->{$key} ?? '') : '';
            if (!is_string($value)) {
                throw new PluginFailure('veratag_setting_corrupt', "Invalid channel path $key.", 500);
            }
            $values[$key] = $value;
        }
        $result['channelDetails'] = [
            'displayName' => $stored instanceof \stdClass ? JsonBoundary::string($stored, 'displayName') : '',
            'paths' => $values,'pushApiStatus' => null,
        ];
        return $result;
    }

    private function pageUrls(): array
    {
        $rows = $this->database->pdo()->query('SELECT p.page_url,COUNT(c.id) AS total FROM pages p JOIN content_items c ON c.page_id=p.id GROUP BY p.id ORDER BY p.page_url')->fetchAll();
        $urls = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['page_url'] ?? null)) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid page filter row.', 500);
            }
            $urls[] = ['pageUrl' => $row['page_url'],'contentCount' => (int)$row['total']];
        }
        return ['pageUrls' => $urls];
    }

    private function contentOverview(array $query): array
    {
        $page = $this->integerQuery($query, 'pageNumber', 1);
        $size = $this->integerQuery($query, 'pageSize', 15);
        if ($page < 1 || $size < 1 || $size > 100) {
            throw new PluginFailure('veratag_pagination_invalid', 'Page or page size is out of range.');
        }
        $sortBy = $this->textQuery($query, 'sortBy');
        if ($sortBy === '') {
            $sortBy = 'ADDED_ORDER';
        }
        $sortDir = strtolower($this->textQuery($query, 'sortDir'));
        if ($sortDir === '') {
            $sortDir = 'desc';
        }
        if (!in_array($sortBy, ['ADDED_ORDER','CONTENT_TYPE','DISCLOSURE_TYPE','PAGE_URL'], true) || !in_array($sortDir, ['asc','desc'], true)) {
            throw new PluginFailure('veratag_content_sort_invalid', 'Unknown content sort option.');
        }
        $filterValues = [];
        foreach (['contentType','disclosureType','pageUrl','issueImpact'] as $name) {
            $filterValues[$name] = $this->stringsQuery($query, $name);
        }
        $disclosed = $this->nullableBooleanQuery($query, 'isDisclosed');
        $search = strtolower($this->textQuery($query, 'searchText'));
        $rows = $this->database->pdo()->query('SELECT c.id AS row_id,p.page_url,c.content_id,c.json_value,o.content_type,o.disclosure_type,o.configuration_ref,o.is_disclosed,o.added_order FROM content_items c JOIN pages p ON c.page_id=p.id JOIN content_overview o ON o.content_item_id=c.id ORDER BY c.id')->fetchAll();
        $filtered = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['json_value'] ?? null) || !is_string($row['content_id'] ?? null) || !is_string($row['page_url'] ?? null)) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid content overview row.', 500);
            }
            $item = JsonBoundary::object(JsonBoundary::decode($row['json_value']), 'content item');
            $display = $item->contentDisplay ?? null;
            $displayText = $display instanceof \stdClass ? implode(' ', array_filter([$display->text ?? null,$display->caption ?? null], 'is_string')) : '';
            if ($search !== '' && !str_contains(strtolower($row['content_id'] . ' ' . $displayText), $search)) {
                continue;
            }
            if (
                ($filterValues['contentType'] !== [] && !in_array($row['content_type'], $filterValues['contentType'], true))
                || ($filterValues['disclosureType'] !== [] && !in_array($row['disclosure_type'], $filterValues['disclosureType'], true))
                || ($filterValues['pageUrl'] !== [] && !in_array($row['page_url'], $filterValues['pageUrl'], true))
                || ($disclosed !== null && ($row['is_disclosed'] === 1) !== $disclosed)
            ) {
                continue;
            }
            $configurationName = null;
            $configuration = null;
            if (is_string($row['configuration_ref'] ?? null) && $row['configuration_ref'] !== '') {
                $look = $this->database->pdo()->prepare('SELECT json_value FROM configurations WHERE ref=:ref');
                $look->execute(['ref' => $row['configuration_ref']]);
                $json = $look->fetchColumn();
                if (is_string($json)) {
                    $configuration = JsonBoundary::object(JsonBoundary::decode($json), 'configuration');
                    $configurationName = JsonBoundary::optionalString($configuration, 'name');
                }
            }
            $issues = $this->issuesForItem($item, $configuration);
            if ($filterValues['issueImpact'] !== []) {
                $impacts = [];
                foreach ($issues as $issue) {
                    if ($issue instanceof \stdClass && is_string($issue->impact ?? null)) {
                        $impacts[] = $issue->impact;
                    }
                }
                if ($impacts === []) {
                    $impacts = ['none'];
                }
                if (array_intersect($impacts, $filterValues['issueImpact']) === []) {
                    continue;
                }
            }
            $filtered[] = [
                'id' => $row['content_id'],'pageUrl' => $row['page_url'],'contentType' => $row['content_type'],
                'contentHtmlTag' => JsonBoundary::string($item, 'contentHtmlTag'),'contentDisplay' => $display,
                'disclosureType' => $row['disclosure_type'],'configurationRef' => $row['configuration_ref'],
                'configurationName' => $configurationName,'isDisclosed' => $row['configuration_ref'] === null ? null : ($row['is_disclosed'] === 1),
                'issues' => $issues,'_addedOrder' => $row['added_order'],
            ];
        }
        $field = match ($sortBy) {
            'ADDED_ORDER'=>'_addedOrder',
            'CONTENT_TYPE'=>'contentType',
            'DISCLOSURE_TYPE'=>'disclosureType',
            'PAGE_URL'=>'pageUrl',
        };
        usort($filtered, static function (array $first, array $second) use ($field, $sortDir): int {
            $order = ($first[$field] ?? '') <=> ($second[$field] ?? '');
            if ($order === 0) {
                $order = $first['_addedOrder'] <=> $second['_addedOrder'];
                return $order;
            }
            return $sortDir === 'desc' ? -$order : $order;
        });
        $total = count($filtered);
        $visible = array_slice($filtered, ($page - 1) * $size, $size);
        foreach ($visible as &$item) {
            unset($item['_addedOrder']);
        }
        unset($item);
        $pages = (int)ceil($total / $size);
        return ['content' => $visible,'totalPages' => $pages,'totalElements' => $total,'pageNumber' => $page - 1,'pageSize' => $size,'first' => $page === 1,'last' => $page >= $pages,'numberOfElements' => count($visible),'empty' => $visible === []];
    }

    /** @return list<\stdClass> */
    private function issuesForItem(\stdClass $item, ?\stdClass $configuration): array
    {
        $issues = [];
        $this->collectIssues($issues, $item);
        if ($configuration === null) {
            return $issues;
        }
        $this->collectIssues($issues, $configuration);
        foreach (JsonBoundary::list($configuration, 'placementRefs') as $ref) {
            if (is_string($ref)) {
                $lookup = $this->database->pdo()->prepare('SELECT json_value FROM placements WHERE ref=:ref');
                $lookup->execute(['ref' => $ref]);
                $json = $lookup->fetchColumn();
                if (is_string($json)) {
                    $this->collectIssues($issues, JsonBoundary::object(JsonBoundary::decode($json), 'placement'));
                }
            }
        }
        $slots = JsonBoundary::object($configuration->slots ?? null, 'configuration slots');
        $seen = [];
        foreach (get_object_vars($slots) as $byLanguage) {
            if (!$byLanguage instanceof \stdClass) {
                continue;
            }
            foreach (get_object_vars($byLanguage) as $choice) {
                if (!$choice instanceof \stdClass || !is_string($choice->templateRef ?? null) || isset($seen[$choice->templateRef])) {
                    continue;
                }
                $seen[$choice->templateRef] = true;
                $lookup = $this->database->pdo()->prepare('SELECT json_value FROM text_templates WHERE ref=:ref');
                $lookup->execute(['ref' => $choice->templateRef]);
                $json = $lookup->fetchColumn();
                if (is_string($json)) {
                    $this->collectIssues($issues, JsonBoundary::object(JsonBoundary::decode($json), 'template'));
                }
            }
        }
        return $issues;
    }

    /** @param list<\stdClass> $issues */
    private function collectIssues(array &$issues, \stdClass $source): void
    {
        $raw = $source->issues ?? [];
        if (!is_array($raw)) {
            throw new PluginFailure('veratag_stored_issues_invalid', 'Stored issues must be a list.', 500);
        }
        foreach ($raw as $issue) {
            $issues[] = JsonBoundary::object($issue, 'issue');
        }
    }

    private function pushStatus(string $siteUrl): array
    {
        $url = rtrim($siteUrl, '/') . '/veratag/v1/push-api/receive';
        if ($this->settings->string('apiKey') === null || $this->settings->string('apiKey') === '') {
            return $this->emptyPushStatus($url);
        }
        $status = $this->backendPush('GET', '/cms-integrations/push-api', null, 'push-api-status.json');
        $status['receivingUrl'] = $url;
        return $status;
    }

    private function configurePush(string $siteUrl): array
    {
        $url = rtrim($siteUrl, '/') . '/veratag/v1/push-api/receive';
        $credential = $this->push->newCredential();
        $result = $this->backendPush('PUT', '/cms-integrations/push-api', JsonBoundary::encode(['endpointUrl' => $url,'secret' => $credential]), 'push-api-configure-response.json');
        $this->push->storeCredential($credential, $this->statusEnabled($result));
        $result['receivingUrl'] = $url;
        return $result;
    }

    private function enablePush(string $raw, string $siteUrl): array
    {
        $input = JsonBoundary::object(JsonBoundary::decode($raw), 'Push configuration');
        if (!is_bool($input->enabled ?? null)) {
            throw new PluginFailure('veratag_push_enabled_invalid', 'Push enabled must be a boolean.');
        }
        $result = $this->backendPush('PATCH', '/cms-integrations/push-api/enabled', JsonBoundary::encode(['enabled' => $input->enabled]), $input->enabled ? 'push-api-enabled-response.json' : 'push-api-disabled-response.json');
        $this->settings->put('pushEnabled', $this->statusEnabled($result));
        $result['receivingUrl'] = rtrim($siteUrl, '/') . '/veratag/v1/push-api/receive';
        return $result;
    }

    private function deletePush(string $siteUrl): array
    {
        $result = $this->backendPush('DELETE', '/cms-integrations/push-api', null, 'push-api-remove-response.json');
        $this->settings->remove('pushBearer');
        $this->settings->put('pushEnabled', false);
        $result['receivingUrl'] = rtrim($siteUrl, '/') . '/veratag/v1/push-api/receive';
        return $result;
    }

    /** @return array<string, bool|string|null> */
    private function emptyPushStatus(string $url): array
    {
        return [
            'configured' => false,'enabled' => false,'endpointUrl' => null,'hasCredential' => false,
            'secretStub' => null,'lastSuccessfulPushAt' => null,'lastPushAttemptAt' => null,
            'lastPushAttemptStatus' => null,'lastPushAttemptStatusMessage' => null,
            'lastSuccessfulPushMessage' => null,'receivingUrl' => $url,
        ];
    }

    /** @return array<string, bool|string|null> */
    private function backendPush(string $method, string $endpoint, ?string $body, ?string $developmentPayload): array
    {
            $raw = $this->backend->request($method, $endpoint, $this->apiKey(), $body)->requireSuccess();
            if ($raw === '' && $method === 'DELETE') {
                return $this->emptyPushStatus('');
            }
            $response = JsonBoundary::object(JsonBoundary::decode($raw), 'Push response');
        $status = [];
        foreach (['configured','enabled','hasCredential'] as $name) {
            if (!is_bool($response->{$name} ?? null)) {
                throw new PluginFailure('veratag_push_status_invalid', "Invalid $name push response field.", 502);
            }
            $status[$name] = $response->{$name};
        }
        foreach (['endpointUrl','secretStub','lastSuccessfulPushAt','lastPushAttemptAt','lastPushAttemptStatus','lastPushAttemptStatusMessage','lastSuccessfulPushMessage'] as $name) {
            $value = $response->{$name} ?? null;
            if ($value !== null && !is_string($value)) {
                throw new PluginFailure('veratag_push_status_invalid', "Invalid $name push response field.", 502);
            }
            $status[$name] = $value;
        }
        return $status;
    }

    private function statusEnabled(array $result): bool
    {
        $enabled = $result['enabled'] ?? null;
        if (!is_bool($enabled)) {
            throw new PluginFailure('veratag_push_status_invalid', 'Push response is missing enabled flag.', 502);
        }
        return $enabled;
    }

    /** @return array{status:string,message:?string} */
    private function compatibility(): array
    {
        $key = $this->settings->string('apiKey');
        if ($key === null || trim($key) === '') {
            return ['status' => 'ok','message' => null];
        }
        try {
            $response = $this->backend->request('GET', '/cms-integrations/push-api', $key);
        } catch (PluginFailure) {
            // Compatibility is only classified by an explicit backend status; transport problems are handled by the relevant feature.
            return ['status' => 'ok','message' => null];
        }
        try {
            $decoded = JsonBoundary::object(JsonBoundary::decode($response->body), 'Backend compatibility status');
        } catch (PluginFailure) {
            // An error response that is not a compatibility status does not classify this installation.
            return ['status' => 'ok','message' => null];
        }
        if (is_string($decoded->status ?? null)) {
            if ($decoded->status === 'CMS_PLUGIN_UPDATE_REQUIRED') {
                return ['status' => 'update_required','message' => is_string($decoded->message ?? null) ? $decoded->message : 'This plugin version is no longer supported. Please update.'];
            }
            if ($decoded->status === 'CMS_PLUGIN_DISABLED') {
                return ['status' => 'disabled','message' => is_string($decoded->message ?? null) ? $decoded->message : 'This integration is currently disabled.'];
            }
        }
        return ['status' => 'ok','message' => null];
    }

    private function updateLanguage(string $raw): array
    {
        $input = JsonBoundary::object(JsonBoundary::decode($raw), 'Language settings');
        $mode = JsonBoundary::string($input, 'preferredMode');
        $language = JsonBoundary::string($input, 'fallbackLanguageBcp47');
        if (!in_array($mode, ['server_preferred','visitor_preferred'], true) || !in_array($language, self::LANGUAGE_CODES, true)) {
            throw new PluginFailure('veratag_language_invalid', 'Unsupported language mode or fallback.');
        }
        $this->backend->request('PUT', '/cms-integrations/visitor-disclosure-language-settings', $this->apiKey(), JsonBoundary::encode(['preferredMode' => $mode,'fallbackLanguageBcp47' => $language]))->requireSuccess();
        $settings = ['preferredMode' => $mode,'fallbackLanguageBcp47' => $language,'hasBeenSynced' => true];
        $this->settings->put('visitorLanguage', $settings);
        return $settings;
    }

    private function unregister(): array
    {
        $warning = null;
        $key = $this->settings->string('apiKey');
        if ($key !== null && $key !== '') {
            try {
                $this->backend->request('DELETE', '/cms-integrations/push-api', $key)->requireSuccess();
            } catch (PluginFailure $error) {
                $warning = $error->getMessage();
            }
        }
        $this->database->clearChannel();
        foreach (glob(dirname($this->storage->path('scripts/cache.js')) . '/*.js') ?: [] as $file) {
            if (!unlink($file)) {
                throw new PluginFailure('veratag_script_cleanup_failed', 'Cannot remove a cached renderer.', 500);
            }
        }
        return ['ok' => true,'backendRemovalWarning' => $warning];
    }

    private function refreshSetup(): array
    {
        $this->storage->provision();
        return $this->hostSetup();
    }

    private function hostSetup(): array
    {
        $beat = $this->settings->string('lastCronHeartbeatAt');
        $cronHealthy = $beat !== null && strtotime($beat) >= time() - 600;
        $checks = [
            ['id' => 'cron','label' => 'Recurring synchronization','state' => $cronHealthy ? 'ok' : 'action_required','detail' => 'Install a server cron entry that runs bin/veratag-tick.php with PHP 8.4 every five minutes, as the web server user and with the Kirby storage directory as its argument; the plugin runs pull and renderer jobs when due.'],
            ['id' => 'storage','label' => 'Private storage','state' => is_writable(dirname($this->storage->path('state.sqlite'))) ? 'ok' : 'action_required','detail' => 'The Kirby site must allow its PHP account to write site/storage/veratag/state.sqlite, scripts and logs, with no HTTP read access.'],
        ];
        return ['title' => 'Kirby plugin setup','checks' => $checks,'actionLabel' => 'Recheck Kirby setup','actionRequired' => !$cronHealthy || !is_writable(dirname($this->storage->path('state.sqlite')))];
    }

    /** @return list<string> */
    private function stringsQuery(array $query, string $key): array
    {
        $value = $query[$key] ?? [];
        if (is_string($value)) {
            $value = [$value];
        }
        if (!is_array($value)) {
            throw new PluginFailure('veratag_query_invalid', "Invalid $key filter.");
        }
        $result = [];
        foreach ($value as $entry) {
            if (!is_string($entry)) {
                throw new PluginFailure('veratag_query_invalid', "Invalid $key filter item.");
            }
            if (trim($entry) !== '') {
                $result[] = trim($entry);
            }
        }
        return $result;
    }

    private function nullableBooleanQuery(array $query, string $key): ?bool
    {
        $value = $query[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if ($value === true || $value === '1' || $value === 'true') {
            return true;
        }
        if ($value === false || $value === '0' || $value === 'false') {
            return false;
        }
        throw new PluginFailure('veratag_query_invalid', "Invalid $key filter.");
    }

    private function integerQuery(array $query, string $name, int $default): int
    {
        $value = $query[$name] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!is_string($value) || preg_match('/^[0-9]+$/D', $value) !== 1) {
            throw new PluginFailure('veratag_pagination_invalid', "Invalid $name pagination value.");
        }
        return (int)$value;
    }

    private function textQuery(array $query, string $name): string
    {
        $value = $query[$name] ?? '';
        if (!is_string($value)) {
            throw new PluginFailure('veratag_query_invalid', "Invalid $name query parameter.");
        }
        return trim($value);
    }

    private function apiKey(): string
    {
        $key = $this->settings->string('apiKey');
        if ($key === null || trim($key) === '') {
            throw new PluginFailure('veratag_pull_key_required', 'API key is not configured.');
        }
        return $key;
    }
}
