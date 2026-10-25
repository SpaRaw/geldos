<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Runs pending migrations when a deploy flag file was uploaded (no SSH on the host).
 * A flag file instead of an HTTP route keeps the web attack surface closed.
 */
#[AsCommand(name: 'deploy:migrate', description: 'Run migrations if storage/app/deploy/migrate.flag exists, then remove the flag')]
final class DeployMigrate extends Command
{
    public function handle(): int
    {
        $flag = storage_path('app/deploy/migrate.flag');

        if (!File::exists($flag)) {
            return self::SUCCESS;
        }

        // Delete first: a failing migration must not re-run every minute.
        if (!File::delete($flag)) {
            $this->error('Cannot delete deploy flag, skipping migration.');

            return self::FAILURE;
        }

        return $this->call('migrate', ['--force' => true]);
    }
}
