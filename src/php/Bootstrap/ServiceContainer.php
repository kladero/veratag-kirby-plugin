<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Bootstrap;

use VeraTag\Kirby\Domain\AdminController;
use VeraTag\Kirby\Domain\FrontendService;
use VeraTag\Kirby\Domain\JobRunner;
use VeraTag\Kirby\Domain\PullService;
use VeraTag\Kirby\Domain\PushService;
use VeraTag\Kirby\Domain\RendererService;
use VeraTag\Kirby\Infrastructure\Database;
use VeraTag\Kirby\Infrastructure\HttpClient;
use VeraTag\Kirby\Infrastructure\PrivateStorage;
use VeraTag\Kirby\Infrastructure\SettingsRepository;
use VeraTag\Kirby\Infrastructure\SnapshotRepository;

final readonly class ServiceContainer
{
    public Database $database;
    public SettingsRepository $settings;
    public PrivateStorage $storage;
    public SnapshotRepository $snapshots;
    public HttpClient $http;
    public PullService $pull;
    public RendererService $renderers;
    public PushService $push;
    public FrontendService $frontend;
    public AdminController $admin;
    public JobRunner $jobs;

    public function __construct(string $storageRoot)
    {
        $this->storage = new PrivateStorage($storageRoot);
        $this->database = new Database($this->storage);
        $this->settings = new SettingsRepository($this->database);
        $this->snapshots = new SnapshotRepository($this->database);
        $this->http = new HttpClient();
        $this->renderers = new RendererService($this->database, $this->storage, $this->http, $this->settings);
        $this->pull = new PullService($this->settings, $this->snapshots, $this->http, $this->renderers);
        $this->push = new PushService($this->database, $this->settings, $this->renderers);
        $this->frontend = new FrontendService($this->database, $this->settings, $this->storage);
        $this->admin = new AdminController($this->database, $this->settings, $this->snapshots, $this->pull, $this->renderers, $this->push, $this->http, $this->storage);
        $this->jobs = new JobRunner($this->storage, $this->settings, $this->pull, $this->renderers);
    }
}
