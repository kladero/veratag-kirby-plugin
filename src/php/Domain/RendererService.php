<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Domain;

use VeraTag\Kirby\Infrastructure\Database;
use VeraTag\Kirby\Infrastructure\HttpClient;
use VeraTag\Kirby\Infrastructure\PluginFailure;
use VeraTag\Kirby\Infrastructure\PrivateStorage;
use VeraTag\Kirby\Infrastructure\SettingsRepository;

final readonly class RendererService
{
    public function __construct(
        private Database $database,
        private PrivateStorage $storage,
        private HttpClient $client,
        private SettingsRepository $settings
    ) {
    }

    public function reconcile(): array
    {
        $rows = $this->database->pdo()->query('SELECT file_name,required_version FROM render_scripts')->fetchAll();
        $key = $this->settings->string('apiKey');
        if ($rows !== [] && ($key === null || $key === '')) {
            throw new PluginFailure('veratag_pull_key_required', 'Pull Synchronization API key is not configured.');
        }
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['file_name'] ?? null) || !is_string($row['required_version'] ?? null)) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid renderer row.', 500);
            }
            $filename = $row['file_name'];
            $version = $row['required_version'];
            $target = $this->storage->script($filename);
            $existing = $this->database->pdo()->prepare('SELECT cached_version FROM render_script_fetch_statuses WHERE file_name=:file');
            $existing->execute(['file' => $filename]);
            if ($existing->fetchColumn() === $version && is_file($target) && is_readable($target)) {
                // A verified local cache satisfies the requirement even after an earlier fetch failed.
                $this->record($filename, $version, true, null);
                continue;
            }
            try {
                    $result = $this->client->request('GET', '/cms-integrations/render-script?version=' . rawurlencode($version), $key, null, 1048576);
                    $javascript = $result->requireSuccess();
                if (trim($javascript) === '' || strlen($javascript) > 1048576) {
                    throw new PluginFailure('veratag_renderer_invalid', 'Renderer response is empty or exceeds 1 MiB.', 502);
                }
                $temporary = $target . '.partial-' . bin2hex(random_bytes(8));
                if (file_put_contents($temporary, $javascript, LOCK_EX) !== strlen($javascript) || !chmod($temporary, 0600) || !rename($temporary, $target)) {
                    throw new PluginFailure('veratag_renderer_write_failed', 'Cannot atomically cache renderer.', 500);
                }
                $this->record($filename, $version, true, null);
            } catch (PluginFailure $error) {
                $this->record($filename, null, false, $error->getMessage());
            }
        }
        $this->settings->put('lastRenderAt', gmdate('c'));
        return $this->status();
    }

    private function record(string $file, ?string $version, bool $ok, ?string $error): void
    {
        $statement = $this->database->pdo()->prepare('INSERT INTO render_script_fetch_statuses(file_name,cached_version,last_fetch_ok,last_fetch_error,last_fetch_at) VALUES(:file,:version,:ok,:error,:at) ON CONFLICT(file_name) DO UPDATE SET cached_version=excluded.cached_version,last_fetch_ok=excluded.last_fetch_ok,last_fetch_error=excluded.last_fetch_error,last_fetch_at=excluded.last_fetch_at');
        $statement->execute(['file' => $file,'version' => $version,'ok' => (int)$ok,'error' => $error,'at' => gmdate('c')]);
    }

    public function status(): array
    {
        $rows = $this->database->pdo()->query('SELECT r.file_name,r.required_version,s.cached_version,s.last_fetch_ok,s.last_fetch_error,s.last_fetch_at FROM render_scripts r LEFT JOIN render_script_fetch_statuses s ON r.file_name=s.file_name ORDER BY r.file_name')->fetchAll();
        $statuses = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid renderer status.', 500);
            }
            if (!is_string($row['file_name'] ?? null) || !is_string($row['required_version'] ?? null)) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid renderer requirement.', 500);
            }
            $file = $row['file_name'];
            $version = $row['required_version'];
            $cached = is_string($row['cached_version'] ?? null) ? $row['cached_version'] : null;
            $isCurrent = $cached === $version && $row['last_fetch_ok'] === 1 && is_file($this->storage->script($file));
            $statuses[] = [
                'fileName' => $file,'requiredVersion' => $version,'cachedVersion' => $cached,
                'lastFetchOk' => $isCurrent,
                'lastFetchErrorMessage' => $isCurrent ? null : (is_string($row['last_fetch_error'] ?? null) ? $row['last_fetch_error'] : null),
                'lastFetchAt' => $row['last_fetch_at'],
            ];
        }
        $ok = !in_array(false, array_column($statuses, 'lastFetchOk'), true);
        $message = $statuses === [] ? 'No render scripts are currently required.'
            : ($ok ? 'All required render scripts are cached.' : 'One or more required render scripts are missing or stale.');
        return ['ok' => $ok,'message' => $message,'statuses' => $statuses];
    }

    /** Remove locally cached JavaScript no longer referenced by any placement. */
    public function prune(): void
    {
        $required = [];
        foreach ($this->database->pdo()->query('SELECT file_name FROM render_scripts')->fetchAll() as $row) {
            if (!is_array($row) || !is_string($row['file_name'] ?? null)) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid renderer requirement.', 500);
            }
            $required[$row['file_name']] = true;
        }
        $directory = dirname($this->storage->script('cache.js'));
        $files = glob($directory . '/*.js');
        if ($files === false) {
            throw new PluginFailure('veratag_renderer_cleanup_failed', 'Cannot list cached render scripts.', 500);
        }
        foreach ($files as $path) {
            $filename = basename($path);
            if (!isset($required[$filename]) && !unlink($path)) {
                throw new PluginFailure('veratag_renderer_cleanup_failed', 'Cannot remove obsolete render script.', 500);
            }
        }
    }

    public function read(string $filename): string
    {
        $query = $this->database->pdo()->prepare('SELECT s.cached_version,r.required_version,s.last_fetch_ok FROM render_script_fetch_statuses s JOIN render_scripts r USING(file_name) WHERE s.file_name=:file');
        $query->execute(['file' => $filename]);
        $row = $query->fetch();
        if (!is_array($row) || !is_string($row['cached_version'] ?? null) || $row['cached_version'] !== $row['required_version'] || $row['last_fetch_ok'] !== 1) {
            throw new PluginFailure('veratag_renderer_not_cached', 'Renderer is not cached at the required version.', 404);
        }
        $script = @file_get_contents($this->storage->script($filename));
        if ($script === false) {
            throw new PluginFailure('veratag_renderer_missing', 'Renderer file is unavailable.', 404);
        }
        return $script;
    }
}
