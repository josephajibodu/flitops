<?php

namespace App\Actions\Backups;

use App\Exceptions\BackupFailedException;
use App\Models\Backup;
use App\Services\Storage\StorageProviderManager;

/**
 * Checks the backup's storage key from Flitops itself before any work starts
 * on the server, so an expired or revoked key fails with a plain message
 * instead of surfacing as a failed command on the server.
 */
class EnsureBackupStorageIsReachable
{
    public function __construct(
        private StorageProviderManager $storageProviderManager,
    ) {}

    /**
     * @param  'backup'|'restore'  $operation
     *
     * @throws BackupFailedException
     */
    public function execute(Backup $backup, string $operation = 'backup'): void
    {
        $storageProvider = $backup->storageProvider;

        if (! $storageProvider) {
            throw new BackupFailedException("This backup's storage provider has been deleted, so the {$operation} couldn't start.");
        }

        $error = $this->storageProviderManager->forAccount($storageProvider)->credentialsError();

        $storageProvider->recordCredentialsCheck($error);

        if ($error !== null) {
            throw new BackupFailedException(sprintf(
                'The "%s" storage provider (%s) can\'t be used right now. %s Update it under Storage providers, then run the %s again.',
                $storageProvider->name,
                $storageProvider->type->label(),
                rtrim($error, '.').'.',
                $operation,
            ));
        }
    }
}
