<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Infrastructure;

use PDO;
use PDOException;
use Throwable;

final class Database
{
    private PDO $connection;

    public function __construct(private readonly PrivateStorage $storage)
    {
        $storage->provision();
        $file = $storage->path('state.sqlite');
        $this->connection = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        if (!chmod($file, 0600)) {
            throw new PluginFailure('veratag_storage_permissions', 'Cannot secure the state database.', 500);
        }
        $this->connection->exec('PRAGMA foreign_keys = ON');
        $this->connection->exec('PRAGMA busy_timeout = 5000');
        $this->migrate();
    }

    public function pdo(): PDO
    {
        return $this->connection;
    }

    private function migrate(): void
    {
        $this->connection->exec('BEGIN IMMEDIATE');
        try {
            $schema = [
                'CREATE TABLE IF NOT EXISTS schema_meta (version INTEGER NOT NULL)',
                'CREATE TABLE IF NOT EXISTS settings (name TEXT PRIMARY KEY, json_value TEXT NOT NULL)',
                'CREATE TABLE IF NOT EXISTS leases (name TEXT PRIMARY KEY, last_started_at INTEGER, last_finished_at INTEGER)',
                'CREATE TABLE IF NOT EXISTS batches (id INTEGER PRIMARY KEY AUTOINCREMENT, synchronized_at TEXT NOT NULL, item_count INTEGER NOT NULL CHECK(item_count >= 0))',
                'CREATE TABLE IF NOT EXISTS configurations (ref TEXT PRIMARY KEY, json_value TEXT NOT NULL)',
                'CREATE TABLE IF NOT EXISTS placements (ref TEXT PRIMARY KEY, json_value TEXT NOT NULL, script_file TEXT, script_version TEXT)',
                'CREATE TABLE IF NOT EXISTS text_templates (ref TEXT PRIMARY KEY, json_value TEXT NOT NULL)',
                'CREATE TABLE IF NOT EXISTS pages (id INTEGER PRIMARY KEY AUTOINCREMENT, page_url TEXT NOT NULL UNIQUE, batch_id INTEGER NOT NULL REFERENCES batches(id))',
                'CREATE TABLE IF NOT EXISTS content_items (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE, content_id TEXT NOT NULL, json_value TEXT NOT NULL, UNIQUE(page_id, content_id))',
                'CREATE TABLE IF NOT EXISTS content_item_issues (content_item_id INTEGER NOT NULL REFERENCES content_items(id) ON DELETE CASCADE, ordinal INTEGER NOT NULL, json_value TEXT NOT NULL, PRIMARY KEY(content_item_id, ordinal))',
                'CREATE TABLE IF NOT EXISTS content_overview (content_item_id INTEGER PRIMARY KEY REFERENCES content_items(id) ON DELETE CASCADE, content_type TEXT NOT NULL, disclosure_type TEXT, configuration_ref TEXT, is_disclosed INTEGER, added_order INTEGER NOT NULL)',
                'CREATE TABLE IF NOT EXISTS render_scripts (file_name TEXT PRIMARY KEY, required_version TEXT NOT NULL)',
                'CREATE TABLE IF NOT EXISTS render_script_fetch_statuses (file_name TEXT PRIMARY KEY REFERENCES render_scripts(file_name) ON DELETE CASCADE, cached_version TEXT, last_fetch_ok INTEGER NOT NULL, last_fetch_error TEXT, last_fetch_at TEXT)',
                'CREATE TABLE IF NOT EXISTS push_received_log (id INTEGER PRIMARY KEY AUTOINCREMENT, received_at TEXT NOT NULL, instruction TEXT NOT NULL, ref TEXT, success INTEGER NOT NULL, error_message TEXT)',
            ];
            foreach ($schema as $statement) {
                $this->connection->exec($statement);
            }
            $version = $this->connection->query('SELECT version FROM schema_meta LIMIT 1')->fetchColumn();
            if ($version === false) {
                $this->connection->exec('INSERT INTO schema_meta(version) VALUES (1)');
            } elseif ((int) $version !== 1) {
                throw new PluginFailure('veratag_schema_version_invalid', 'Unknown database schema version.', 500);
            }
            $this->connection->exec('COMMIT');
        } catch (Throwable $error) {
            $this->connection->exec('ROLLBACK');
            throw $error;
        }
    }

    /** Transaction boundary: only validated operations may mutate the model. */
    public function transact(\Closure $operation): void
    {
        $this->connection->exec('BEGIN IMMEDIATE');
        try {
            $operation($this->connection);
            $this->connection->exec('COMMIT');
        } catch (Throwable $error) {
            $this->connection->exec('ROLLBACK');
            throw $error;
        }
    }

    public function clearChannel(): void
    {
        $this->transact(function (PDO $db): void {
            foreach (['push_received_log','render_script_fetch_statuses','render_scripts','content_item_issues','content_overview','content_items','pages','text_templates','placements','configurations','batches','leases','settings'] as $table) {
                $db->exec('DELETE FROM ' . $table);
            }
        });
    }
}
