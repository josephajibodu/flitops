<?php

namespace App\Actions\Backups;

use App\Exceptions\BackupFailedException;
use App\Models\Backup;
use App\Services\Storage\StorageProviderManager;
use Throwable;

/**
 * Delete a backup's file from storage, then the backup itself. When the file
 * can't be removed the backup is kept, so it never looks gone while the file
 * still sits (and is billed) in the user's bucket.
 */
class DeleteBackup
{
    public function __construct(private StorageProviderManager $storageProviderManager) {}

    /**
     * @throws BackupFailedException when the file couldn't be deleted from storage
     */
    public function execute(Backup $backup): void
    {
        $storageProvider = $backup->storageProvider;

        if ($backup->storage_path && $storageProvider) {
            try {
                $this->storageProviderManager->forAccount($storageProvider)->delete($backup->storage_path);
            } catch (Throwable $e) {
                report($e);

                // The storage's own reason is on the exception underneath.
                $reason = $e->getPrevious()?->getMessage() ?: $e->getMessage();

                throw new BackupFailedException(
                    "Couldn't delete the backup file from \"{$storageProvider->name}\", so the backup was kept. {$reason}",
                    previous: $e,
                );
            }
        }

        $backup->delete();
    }
}
