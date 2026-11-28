<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Infrastructure;

use PDO;

final readonly class SettingsRepository
{
    public function __construct(private Database $database)
    {
    }

    /** Database JSON decode boundary; absent setting is represented by null. */
    public function value(string $name): mixed
    {
        $statement = $this->database->pdo()->prepare('SELECT json_value FROM settings WHERE name = :name');
        $statement->execute(['name' => $name]);
        $json = $statement->fetchColumn();
        if ($json === false) {
            return null;
        }
        if (!is_string($json)) {
            throw new PluginFailure('veratag_setting_corrupt', 'A stored setting is not JSON text.', 500);
        }
        return JsonBoundary::decode($json);
    }

    public function string(string $name): ?string
    {
        $value = $this->value($name);
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new PluginFailure('veratag_setting_corrupt', "The $name setting is not a string.", 500);
        }
        return $value;
    }

    public function boolean(string $name): ?bool
    {
        $value = $this->value($name);
        if ($value === null) {
            return null;
        }
        if (!is_bool($value)) {
            throw new PluginFailure('veratag_setting_corrupt', "The $name setting is not a boolean.", 500);
        }
        return $value;
    }

    /** Boundary: accepts values validated by callers, serializes once. */
    public function put(string $name, mixed $value): void
    {
        $statement = $this->database->pdo()->prepare('INSERT INTO settings(name,json_value) VALUES(:name,:json) ON CONFLICT(name) DO UPDATE SET json_value=excluded.json_value');
        $statement->execute(['name' => $name, 'json' => JsonBoundary::encode($value)]);
    }

    public function remove(string $name): void
    {
        $statement = $this->database->pdo()->prepare('DELETE FROM settings WHERE name=:name');
        $statement->execute(['name' => $name]);
    }
}
