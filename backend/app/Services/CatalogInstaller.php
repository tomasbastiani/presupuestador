<?php

namespace App\Services;

use App\Models\Company;
use App\Models\ConsumptionRule;
use App\Models\LaborTask;
use App\Models\Material;
use App\Models\Price;
use App\Models\Trade;
use App\Models\WorkItem;
use App\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Instala el catálogo de ejemplo (rubros, materiales, tareas, partidas, reglas y
 * precios "seed_example") a partir de los JSON de database/data/catalog.
 * Agregar un rubro = agregar un JSON: no requiere código.
 */
class CatalogInstaller
{
    public function __construct(private ?string $directory = null)
    {
        $this->directory ??= database_path('data/catalog');
    }

    /** @return array<int, string> rutas de los archivos de catálogo disponibles */
    public function files(): array
    {
        $files = glob($this->directory.'/*.json') ?: [];
        sort($files);

        return $files;
    }

    /**
     * @param  array<int, string>|null  $onlyTrades  códigos de rubro a instalar (null = todos los "default")
     */
    public function install(Company $company, ?array $onlyTrades = null, ?int $userId = null, ?CarbonImmutable $today = null): void
    {
        $today ??= CarbonImmutable::today();

        CompanyContext::run($company->id, function () use ($company, $onlyTrades, $userId, $today) {
            DB::transaction(function () use ($company, $onlyTrades, $userId, $today) {
                foreach ($this->files() as $file) {
                    $data = json_decode(file_get_contents($file), true);
                    if (! is_array($data) || empty($data['trade']['code'])) {
                        throw new RuntimeException("Catálogo inválido: {$file}");
                    }
                    $code = $data['trade']['code'];
                    $isOptional = (bool) ($data['optional'] ?? false);
                    if ($onlyTrades !== null ? ! in_array($code, $onlyTrades, true) : $isOptional) {
                        continue;
                    }
                    $this->installTrade($company, $data, $userId, $today);
                }
            });
        });
    }

    public function installTrade(Company $company, array $data, ?int $userId, CarbonImmutable $today): Trade
    {
        $trade = Trade::updateOrCreate(
            ['company_id' => $company->id, 'code' => $data['trade']['code']],
            [
                'name' => $data['trade']['name'],
                'sequence' => $data['trade']['sequence'] ?? 10,
                'default_crew_size' => $data['trade']['default_crew_size'] ?? 2,
                'constants' => $data['trade']['constants'] ?? [],
                'is_active' => true,
            ]
        );

        $materials = [];
        foreach ($data['materials'] ?? [] as $m) {
            $material = Material::updateOrCreate(
                ['company_id' => $company->id, 'code' => $m['code']],
                [
                    'trade_id' => $trade->id, 'name' => $m['name'], 'unit' => $m['unit'],
                    'pack_size' => (string) ($m['pack_size'] ?? 1), 'pack_label' => $m['pack_label'] ?? null, 'is_active' => true,
                ]
            );
            $materials[$m['code']] = $material;
            $this->seedPrice($company, Material::PRICE_TYPE, $material->id, $m, $userId, $today);
        }

        $tasks = [];
        foreach ($data['labor_tasks'] ?? [] as $t) {
            $task = LaborTask::updateOrCreate(
                ['company_id' => $company->id, 'code' => $t['code']],
                [
                    'trade_id' => $trade->id, 'name' => $t['name'], 'unit' => $t['unit'],
                    'hours_per_unit' => (string) $t['hours_per_unit'], 'is_active' => true,
                ]
            );
            $tasks[$t['code']] = $task;
            $this->seedPrice($company, LaborTask::PRICE_TYPE, $task->id, $t, $userId, $today);
        }

        foreach ($data['work_items'] ?? [] as $w) {
            $workItem = WorkItem::updateOrCreate(
                ['company_id' => $company->id, 'code' => $w['code']],
                [
                    'trade_id' => $trade->id, 'name' => $w['name'], 'description_template' => $w['description_template'] ?? null,
                    'measure_unit' => $w['measure_unit'], 'quantity_formula' => $w['quantity_formula'],
                    'parameters' => $w['parameters'] ?? [], 'keywords' => $w['keywords'] ?? [], 'is_active' => true,
                ]
            );
            $workItem->rules()->delete();
            foreach ($w['rules'] ?? [] as $i => $r) {
                $material = isset($r['material']) ? ($materials[$r['material']] ?? Material::where('code', $r['material'])->first()) : null;
                $task = isset($r['labor_task']) ? ($tasks[$r['labor_task']] ?? LaborTask::where('code', $r['labor_task'])->first()) : null;
                if (($r['kind'] === 'material' && ! $material) || ($r['kind'] === 'labor' && ! $task)) {
                    throw new RuntimeException("Regla de {$w['code']} referencia un material o tarea inexistente.");
                }
                ConsumptionRule::create([
                    'work_item_id' => $workItem->id,
                    'kind' => $r['kind'],
                    'material_id' => $material?->id,
                    'labor_task_id' => $task?->id,
                    'formula' => $r['formula'],
                    'waste_pct' => (string) ($r['waste_pct'] ?? 0),
                    'condition' => $r['condition'] ?? null,
                    'explanation_template' => $r['explanation_template'] ?? null,
                    'sort_order' => ($i + 1) * 10,
                ]);
            }
        }

        return $trade;
    }

    private function seedPrice(Company $company, string $type, int $id, array $row, ?int $userId, CarbonImmutable $today): void
    {
        if (! isset($row['price'])) {
            return;
        }
        $exists = Price::where('priceable_type', $type)->where('priceable_id', $id)->exists();
        if ($exists) {
            return;
        }
        Price::create([
            'company_id' => $company->id,
            'priceable_type' => $type,
            'priceable_id' => $id,
            'price' => (string) $row['price'],
            'valid_from' => $today->subDays((int) ($row['price_age_days'] ?? 3))->toDateString(),
            'source' => 'seed_example',
            'created_by' => $userId,
        ]);
    }
}
