<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Domain;

use PDOException;
use VeraTag\Kirby\Infrastructure\HttpClient;
use VeraTag\Kirby\Infrastructure\JsonBoundary;
use VeraTag\Kirby\Infrastructure\PluginFailure;
use VeraTag\Kirby\Infrastructure\SettingsRepository;
use VeraTag\Kirby\Infrastructure\SnapshotRepository;

final readonly class PullService
{
    public function __construct(
        private SettingsRepository $settings,
        private SnapshotRepository $snapshots,
        private HttpClient $client,
        private RendererService $renderers
    ) {
    }

    public function run(): array
    {
        $key = $this->settings->string('apiKey');
        if ($key === null || trim($key) === '') {
            throw new PluginFailure('veratag_pull_key_required', 'Pull Synchronization API key is not configured.');
        }
        $this->settings->put('lastPullAttemptAt', gmdate('c'));
        try {
            // Only this named outer operation converts known transport/boundary failures into status.
                $result = $this->client->request('GET', '/cms-integrations/pull-synchronization', $key);
            $snapshot = ChannelSnapshot::fromJson($result->requireSuccess());
            $this->snapshots->replace($snapshot);
            $this->settings->put('channelDetails', $snapshot->channelDetails);
            // A full pull makes newly required scripts eligible for immediate reconciliation.
            $this->renderers->prune();
            $this->renderers->reconcile();
            $mode = $snapshot->channelDetails->visitorPreferredDisclosureLanguageMode ?? null;
            $fallback = $snapshot->channelDetails->visitorFallbackDisclosureLanguageBcp47 ?? null;
            if (is_string($mode) && is_string($fallback) && $mode !== '' && $fallback !== '') {
                $this->settings->put('visitorLanguage', ['preferredMode' => $mode,'fallbackLanguageBcp47' => $fallback,'hasBeenSynced' => true]);
            }
            $this->settings->put('lastPullSuccessAt', gmdate('c'));
            $this->settings->put('hasConnectedSuccessfullyAtLeastOnce', true);
            $this->settings->put('nextPullAt', gmdate('c', time() + 2700));
            $status = $this->status(true, $result->status, 'OK', 'Successfully synchronized channel disclosures.', $snapshot->countItems(), 'remote-backend-response');
            $this->settings->put('lastPullStatus', $status);
            return array_merge($this->summary(), ['batchId' => $this->snapshots->latestBatchId(),'message' => $status['message'],'ok' => true]);
        } catch (PluginFailure $error) {
            $status = $this->status(false, $error->httpStatus, 'Failure', $error->getMessage(), null, 'local-plugin');
            $this->settings->put('lastPullStatus', $status);
            $this->settings->put('nextPullAt', gmdate('c', time() + 2700));
            throw $error;
        } catch (PDOException $error) {
            // The pull boundary reports a failed local snapshot commit as a typed failure.
            $failure = new PluginFailure('veratag_pull_storage_failure', 'Unable to store synchronized disclosures.', 500);
            $this->settings->put('lastPullStatus', $this->status(false, 500, 'Failure', $failure->getMessage(), null, 'local-plugin'));
            $this->settings->put('nextPullAt', gmdate('c', time() + 2700));
            throw $failure;
        }
    }

    /** @return array<string, int|bool|string|null> */
    private function status(bool $ok, int $code, string $text, string $message, ?int $count, string $source): array
    {
        return ['httpResponseCode' => $code,'httpStatusText' => $text,'message' => $message,'ok' => $ok,'receivedDisclosureEntryCount' => $count,'statusSource' => $source,'updated_at' => gmdate('c')];
    }

    public function summary(): array
    {
        $value = $this->settings->value('lastPullStatus');
        if ($value !== null && !$value instanceof \stdClass) {
            throw new PluginFailure('veratag_setting_corrupt', 'Invalid pull status.', 500);
        }
        $status = $value ?? (object) $this->status(false, 0, '', '', null, 'local-plugin');
        $last = $this->snapshots->latestTime();
        return [
            'entryCount' => $status->receivedDisclosureEntryCount,
            'lastPullSynchronizationStatus' => $status,
            'nextPullSynchronizationAt' => $this->settings->string('nextPullAt'),
            'storedContentCount' => $this->snapshots->count(),
            'storedContentSynchronizedAt' => $last,
        ];
    }
}
