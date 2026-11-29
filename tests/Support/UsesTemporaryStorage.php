<?php

namespace Tests\Support;

/**
 * Gives a test its own throwaway storage folder, so files it writes (the
 * install lock, uploads, reports) never land in the real storage/.
 *
 * Clean-up only ever deletes the folder this trait created. If setUp() fails
 * before the folder is made (e.g. the database is down), nothing is deleted:
 * storage_path() would still be the real storage/ at that point.
 */
trait UsesTemporaryStorage
{
    private ?string $temporaryStorage = null;

    protected function useTemporaryStorage(): void
    {
        $this->temporaryStorage = sys_get_temp_dir().'/iso-test-'.bin2hex(random_bytes(6));
        $this->app->useStoragePath($this->temporaryStorage);
        foreach (['app', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            mkdir($this->temporaryStorage.'/'.$dir, 0755, true);
        }
    }

    protected function removeTemporaryStorage(): void
    {
        $folder = $this->temporaryStorage;
        $this->temporaryStorage = null;
        if ($folder !== null && str_starts_with($folder, sys_get_temp_dir().'/iso-test-') && is_dir($folder)) {
            exec('rm -rf '.escapeshellarg($folder));
        }
    }
}
