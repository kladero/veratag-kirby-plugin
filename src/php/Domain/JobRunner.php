<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Domain;

use VeraTag\Kirby\Infrastructure\PluginFailure;
use VeraTag\Kirby\Infrastructure\PrivateStorage;
use VeraTag\Kirby\Infrastructure\SettingsRepository;

final readonly class JobRunner
{
    public function __construct(
        private PrivateStorage $storage,
        private SettingsRepository $settings,
        private PullService $pull,
        private RendererService $renderers
    ) {
    }

    public function tick(): void
    {
        $lockPath = $this->storage->path('tick.lock');
        $stream = fopen($lockPath, 'c+');
        if ($stream === false || !flock($stream, LOCK_EX | LOCK_NB)) {
            throw new PluginFailure('veratag_tick_locked', 'Another scheduler is already running.', 409);
        }
        try {
            $this->settings->put('lastCronHeartbeatAt', gmdate('c'));
            foreach (['pull','renderer'] as $name) {
                $key = $name === 'pull' ? 'nextPullAt' : 'nextRendererAt';
                $due = $this->settings->string($key);
                if (($this->settings->string('apiKey') ?? '') === '' || ($due !== null && strtotime($due) > time())) {
                    continue;
                }
                try {
                    if ($name === 'pull') {
                        $this->pull->run();
                    } else {
                        $this->renderers->reconcile();
                    }
                } catch (PluginFailure $error) {
                    $this->settings->put('lastJobError', $error->getMessage());
                }
                $this->settings->put($key, gmdate('c', time() + 2700));
            }
        } finally {
            flock($stream, LOCK_UN);
            fclose($stream);
        }
    }
}
