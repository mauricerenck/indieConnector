<?php

namespace mauricerenck\IndieConnector;

use Exception;
use Kirby\Database\Database;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;

class Migrations
{
    protected OptionHandler $options;
    protected IndieConnectorDatabase $indieDb;

    public function __construct(?OptionHandler $options = null, ?IndieConnectorDatabase $indieDatabase = null)
    {
        $this->options = $options ?? new OptionHandler();
        $this->indieDb = $indieDatabase ?? new IndieConnectorDatabase();
    }

    /**
     * Runs all migrations if not disabled
     *
     * @return void
     */
    public function migrate(): void
    {
        try {
            if ($this->options->get('disableMigrations', false)) {
                return;
            }

            $opt_sqlitePath = $this->options->get('sqlitePath'); // default in options.php
            if (!file_exists($opt_sqlitePath)) {
                mkdir($opt_sqlitePath);
            }

            $pluginPath = str_replace('lib', '', __DIR__);
            $migrationPath = $pluginPath . '/migrations/';

            if (!Dir::exists($migrationPath)) {
                return;
            }

            if (!Dir::isReadable($migrationPath)) {
                return;
            }

            $versionResult = $this->indieDb->select(
                table: 'migrations',
                fields: ['version'],
                order: 'ORDER BY version DESC',
                limit: 1
            );

            $lastMigration = ($versionResult !== false && $versionResult->count() > 0) ? (int) $versionResult->first()->version : 0;
            $migrationFiles = Dir::files($migrationPath, ['.', '..'], true);
            foreach ($migrationFiles as $migration) {
                $version = (int) str_replace(['database_', '.sql'], ['', ''], F::filename($migration));
                $migrationStructures = explode(';', F::read($migration));

                if ($lastMigration < $version) {
                    foreach ($migrationStructures as $query) {
                        if (!empty(trim($query))) {
                            $this->indieDb->execute(trim($query));
                        }
                    }

                    $this->indieDb->insert(
                        table: 'migrations',
                        values: ['version' => $version]
                    );
                }
            }
        } catch (Exception $_e) {
            // die gracefully
            return;
        }
    }
}
