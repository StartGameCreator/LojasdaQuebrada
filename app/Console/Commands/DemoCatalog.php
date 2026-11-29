<?php

namespace App\Console\Commands;

use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Console\Command;

/** Catálogo fictício para apresentações. */
class DemoCatalog extends Command
{
    protected $signature = 'demo:catalog {--clear : Remove os dados de demonstração}';

    protected $description = 'Cria (ou remove com --clear) lojas, produtos e avaliações fictícios para apresentação';

    public function handle(): int
    {
        if ($this->option('clear')) {
            DemoCatalogSeeder::purge();
            $this->info('Dados de demonstração removidos.');

            return self::SUCCESS;
        }

        $this->callSilent('storage:link'); // garante /storage para as fotos (ignora se já existir)
        $this->call('db:seed', ['--class' => DemoCatalogSeeder::class, '--force' => true]);

        return self::SUCCESS;
    }
}
