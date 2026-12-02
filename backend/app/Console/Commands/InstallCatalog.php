<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CatalogInstaller;
use Illuminate\Console\Command;

/**
 * Instala (o actualiza) rubros del catálogo de ejemplo desde database/data/catalog/*.json.
 * Ejemplo: php artisan catalog:install pisos --company=reformas-del-sur
 */
class InstallCatalog extends Command
{
    protected $signature = 'catalog:install {trades* : Códigos de rubro (por ejemplo: pisos)} {--company= : Slug de la empresa (por defecto, todas)}';

    protected $description = 'Instala rubros del catálogo de ejemplo (archivos JSON de database/data/catalog) en una o todas las empresas';

    public function handle(CatalogInstaller $installer): int
    {
        $query = Company::query();
        if ($slug = $this->option('company')) {
            $query->where('slug', $slug);
        }
        $companies = $query->get();
        if ($companies->isEmpty()) {
            $this->error('No se encontró la empresa.');

            return self::FAILURE;
        }

        $available = collect($installer->files())->map(fn ($f) => json_decode(file_get_contents($f), true)['trade']['code'] ?? null)->filter()->all();
        $unknown = array_diff($this->argument('trades'), $available);
        if ($unknown) {
            $this->error('Rubros inexistentes: '.implode(', ', $unknown).'. Disponibles: '.implode(', ', $available));

            return self::FAILURE;
        }

        foreach ($companies as $company) {
            $installer->install($company, $this->argument('trades'));
            $this->info("Instalado en {$company->name}: ".implode(', ', $this->argument('trades')));
        }

        return self::SUCCESS;
    }
}
