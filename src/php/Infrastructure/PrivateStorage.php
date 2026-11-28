<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Infrastructure;

final readonly class PrivateStorage
{
    public function __construct(public string $storageRoot)
    {
        if ($storageRoot === '' || !is_dir($storageRoot)) {
            throw new PluginFailure('veratag_invalid_storage_root', 'Kirby storage root does not exist.', 500);
        }
    }

    public function path(string $suffix): string
    {
        if (!preg_match('~^[a-zA-Z0-9_.-]+(?:/[a-zA-Z0-9_.-]+)*$~D', $suffix) || str_contains($suffix, '..')) {
            throw new PluginFailure('veratag_invalid_storage_path', 'Invalid private storage path.', 500);
        }
        return $this->storageRoot . '/veratag/' . $suffix;
    }

    public function provision(): void
    {
        $base = $this->storageRoot . '/veratag';
        foreach ([$base, $base . '/scripts', $base . '/logs'] as $directory) {
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new PluginFailure('veratag_storage_unwritable', "Cannot create private directory $directory.", 500);
            }
            if (!chmod($directory, 0700)) {
                throw new PluginFailure('veratag_storage_permissions', "Cannot secure private directory $directory.", 500);
            }
        }
    }

    public function script(string $fileName): string
    {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,100}\.js$/D', $fileName) !== 1) {
            throw new PluginFailure('veratag_script_name_invalid', 'Renderer filename is not allowlisted.');
        }
        return $this->path('scripts/' . $fileName);
    }
}
