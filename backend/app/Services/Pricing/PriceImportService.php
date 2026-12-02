<?php

namespace App\Services\Pricing;

use App\Exceptions\BusinessException;
use App\Models\Company;
use App\Models\LaborTask;
use App\Models\Material;
use App\Models\PriceImport;
use App\Models\UsageEvent;
use App\Support\Dec;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Importación de precios desde CSV (columnas: tipo, codigo, precio).
 * Flujo: vista previa con errores por fila → aplicar → rollback.
 */
class PriceImportService
{
    public const TEMPLATE = "tipo;codigo;precio\nmaterial;pintura.latex_interior;98500,00\nmano_obra;pintura.mo_paredes;2700\n";

    public function __construct(private PriceService $prices, private PriceResolver $resolver)
    {
    }

    public function preview(Company $company, UploadedFile $file, string $validFrom, ?int $userId): PriceImport
    {
        $path = $file->store('price-imports/'.$company->id, 'local');
        $content = file_get_contents($file->getRealPath());

        return $this->previewFromString($company, $content, $validFrom, $userId, $path);
    }

    public function previewFromString(Company $company, string $content, string $validFrom, ?int $userId, ?string $path = null): PriceImport
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // BOM de Excel
        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        $delimiter = $this->detectDelimiter($lines[0] ?? '');
        $header = array_map(fn ($h) => $this->normalizeHeader($h), str_getcsv(array_shift($lines) ?? '', $delimiter));

        $idx = ['tipo' => array_search('tipo', $header, true), 'codigo' => array_search('codigo', $header, true), 'precio' => array_search('precio', $header, true)];
        if (in_array(false, $idx, true)) {
            throw new BusinessException('El CSV tiene que tener las columnas: tipo, codigo, precio.');
        }

        $materials = Material::query()->get()->keyBy('code');
        $tasks = LaborTask::query()->get()->keyBy('code');
        $current = $this->resolver->mapFor($company->id, $validFrom);

        $rows = [];
        $errors = [];
        $seen = [];
        foreach ($lines as $i => $line) {
            $rowNumber = $i + 2; // fila 1 = encabezado
            if (trim($line) === '') {
                continue;
            }
            $cols = str_getcsv($line, $delimiter);
            $tipo = mb_strtolower(trim($cols[$idx['tipo']] ?? ''));
            $codigo = trim($cols[$idx['codigo']] ?? '');
            $precioRaw = trim(str_replace('$', '', $cols[$idx['precio']] ?? ''));

            $type = match ($tipo) {
                'material', 'materiales' => Material::PRICE_TYPE,
                'mano_obra', 'mano de obra', 'mo', 'labor', 'tarea' => LaborTask::PRICE_TYPE,
                default => null,
            };
            if (! $type) {
                $errors[] = ['row' => $rowNumber, 'message' => "Tipo \"{$tipo}\" inválido (usar material o mano_obra)."];

                continue;
            }
            $model = $type === Material::PRICE_TYPE ? ($materials[$codigo] ?? null) : ($tasks[$codigo] ?? null);
            if (! $model) {
                $errors[] = ['row' => $rowNumber, 'message' => "No existe el código \"{$codigo}\"."];

                continue;
            }
            $normalized = Dec::normalizeString($precioRaw);
            if ($normalized === null || Dec::of($normalized)->isNegativeOrZero()) {
                $errors[] = ['row' => $rowNumber, 'message' => "Precio \"{$precioRaw}\" inválido."];

                continue;
            }
            if (isset($seen[$type.':'.$model->id])) {
                $errors[] = ['row' => $rowNumber, 'message' => "El código \"{$codigo}\" está repetido (fila {$seen[$type.':'.$model->id]})."];

                continue;
            }
            $seen[$type.':'.$model->id] = $rowNumber;
            $before = $current[$type.':'.$model->id] ?? null;
            $rows[] = [
                'row' => $rowNumber,
                'tipo' => $type,
                'priceable_id' => $model->id,
                'codigo' => $codigo,
                'nombre' => $model->name,
                'precio_actual' => $before?->price,
                'precio_nuevo' => (string) Dec::money($normalized),
            ];
        }

        return PriceImport::create([
            'company_id' => $company->id,
            'user_id' => $userId,
            'file_path' => $path,
            'status' => 'preview',
            'valid_from' => $validFrom,
            'rows_total' => count($rows) + count($errors),
            'rows_ok' => count($rows),
            'rows_error' => count($errors),
            'errors' => $errors,
            'rows' => $rows,
        ]);
    }

    /** Aplica las filas válidas de la vista previa. */
    public function apply(PriceImport $import, ?int $userId): PriceImport
    {
        if ($import->status !== 'preview') {
            throw new BusinessException('Esta importación ya fue aplicada o revertida.');
        }
        if (! $import->rows_ok) {
            throw new BusinessException('La importación no tiene filas válidas para aplicar.');
        }

        DB::transaction(function () use ($import, $userId) {
            foreach ($import->rows as $r) {
                $this->prices->create($r['tipo'], $r['priceable_id'], $r['precio_nuevo'], $import->valid_from->toDateString(), 'import', $userId, $import->id);
            }
            $import->update(['status' => 'applied']);
        });
        $this->resolver->flush();
        UsageEvent::record(UsageEvent::PRICES_UPDATED, ['mode' => 'import', 'import_id' => $import->id, 'count' => $import->rows_ok], $import->company_id);

        return $import->fresh();
    }

    /** Revierte: borra los precios creados por la importación (vuelven a regir los anteriores). */
    public function rollback(PriceImport $import): PriceImport
    {
        if ($import->status !== 'applied') {
            throw new BusinessException('Solo se puede revertir una importación aplicada.');
        }
        DB::transaction(function () use ($import) {
            $import->prices()->delete();
            $import->update(['status' => 'rolled_back']);
        });
        $this->resolver->flush();

        return $import->fresh();
    }

    public function present(PriceImport $import): array
    {
        return array_merge($import->only(['id', 'status', 'rows_total', 'rows_ok', 'rows_error', 'errors', 'created_at']), [
            'valid_from' => $import->valid_from?->toDateString(),
            'preview' => $import->rows ?? [],
        ]);
    }

    private function detectDelimiter(string $line): string
    {
        return substr_count($line, ';') >= substr_count($line, ',') ? ';' : ',';
    }

    private function normalizeHeader(string $h): string
    {
        $h = mb_strtolower(trim($h));

        return strtr($h, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'código' => 'codigo']);
    }
}
