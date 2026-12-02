<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\QuoteNote;
use App\Models\QuoteStatusHistory;
use App\Models\User;
use App\Services\Interpretation\InterpretationService;
use App\Services\Quotes\QuoteLifecycle;
use App\Services\Quotes\QuotePdfService;
use App\Services\Quotes\QuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Unos 15 presupuestos de demo en distintos estados (incluye los 4 pedidos de ejemplo de la SPEC).
 * Se interpretan con el driver fake para no depender de la IA.
 */
class DemoQuotesSeeder extends Seeder
{
    public function run(InterpretationService $interpreter, QuoteLifecycle $lifecycle, QuoteService $quotes, QuotePdfService $pdf): void
    {
        config(['ai.driver' => 'fake']);
        $company = Company::where('slug', 'reformas-del-sur')->firstOrFail();
        $owner = User::withoutGlobalScopes()->where('email', 'owner@demo.test')->firstOrFail();
        $estimator = User::withoutGlobalScopes()->where('email', 'presupuestista@demo.test')->firstOrFail();
        $customers = Customer::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('id')->get()->values();
        $today = CarbonImmutable::today();

        $requests = [
            // [texto, cliente, estado, días atrás, usuario]
            ['Pintar departamento de 3 ambientes, 65 m² cubiertos, paredes y cielorrasos, látex interior blanco, 2 manos. Algunas paredes tienen humedad.', 0, 'draft', 0, $estimator],
            ['Tabique de durlock de 4 m de largo por 2,60 de alto, ambas caras, con lana de vidrio.', 1, 'sent', 2, $estimator],
            ['Cielorraso de durlock en living de 5 x 4 y pintarlo con 2 manos.', 2, 'accepted', 12, $owner],
            ['Pintar paredes de una oficina de 40 m2 con enduido completo.', 3, 'sent', 5, $estimator],
            ['Pintar paredes de 120 m2 en el hall del consorcio, 3 manos.', 0, 'accepted', 20, $owner],
            ['Tabique de durlock de 6 m de largo, una cara.', 1, 'rejected', 25, $estimator],
            ['Pintar cielorrasos de 80 m2 con látex.', 2, 'expired', 30, $owner],
            ['Pintar departamento de 2 ambientes, 45 m2 cubiertos, paredes y cielorrasos.', 3, 'sent', 1, $estimator],
            ['Cielorraso de durlock en cocina de 3 x 2,5.', 0, 'draft', 0, $owner],
            ['Tabique de durlock de 3,5 m de largo por 2,40 de alto con lana de vidrio. Pintar paredes de 30 m2.', 1, 'accepted', 8, $estimator],
            ['Pintar paredes de 60 m2 del local con enduido.', 2, 'sent', 6, $owner],
            ['Pintar paredes de 25 m2 de un dormitorio. Cambiar zócalos de madera.', 3, 'draft', 0, $estimator],
            ['Cielorraso de durlock en oficina de 6 x 4 y pintarlo con 2 manos.', 0, 'rejected', 18, $owner],
        ];

        $created = [];
        foreach ($requests as [$text, $ci, $status, $daysAgo, $user]) {
            $quote = $interpreter->interpretAndCreate($company, $user, $text, ['customer_id' => $customers[$ci]->id]);
            $this->moveTo($quote, $status, $daysAgo, $user, $lifecycle, $pdf, $today);
            $created[] = $quote;
        }

        // Una versión 2 renegociada (del tabique enviado)
        $v1 = $created[1]->fresh();
        $v2 = $lifecycle->newVersion($v1, $owner);
        $v2->update(['margin_pct' => '25.00']);
        app(\App\Services\Calculation\QuoteCalculator::class)->recalculate($v2);
        QuoteNote::create(['quote_id' => $v2->id, 'user_id' => $owner->id, 'body' => 'El cliente pidió bajar el precio: se ajustó el margen al 25 %.']);

        // Uno armado a mano
        $manual = $quotes->create($company, $owner, ['customer_id' => $customers[1]->id, 'title' => 'Retiro de escombros y flete']);
        $item = $quotes->addManualItem($manual, ['description' => 'Retiro de escombros', 'quantity' => 1, 'unit' => 'u']);
        $quotes->addOtherLine($manual, $item, ['description' => 'Volquete', 'quantity' => 1, 'unit_price' => '85000']);
        $quotes->addOtherLine($manual, $item, ['description' => 'Flete', 'quantity' => 1, 'unit_price' => '30000']);
    }

    private function moveTo(Quote $quote, string $status, int $daysAgo, User $user, QuoteLifecycle $lifecycle, QuotePdfService $pdf, CarbonImmutable $today): void
    {
        $created = $today->subDays($daysAgo)->setTime(10, 0);
        $quote->forceFill(['created_at' => $created])->save();
        QuoteStatusHistory::where('quote_id', $quote->id)->update(['created_at' => $created]);
        if ($status === 'draft') {
            return;
        }

        $quote->assumptions()->update(['status' => 'confirmed']);
        $validity = (int) $quote->company->quote_validity_days;
        $sentAt = $created->addHours(3);
        $quote->forceFill(['status' => 'sent', 'sent_at' => $sentAt, 'valid_until' => $sentAt->addDays($validity)->toDateString()])->save();
        $pdf->store($quote->fresh());
        QuoteStatusHistory::forceCreate(['quote_id' => $quote->id, 'user_id' => $user->id, 'from_status' => 'draft', 'to_status' => 'sent', 'created_at' => $sentAt]);
        \App\Models\UsageEvent::create(['company_id' => $quote->company_id, 'user_id' => $user->id, 'type' => 'QUOTE_SENT', 'payload' => ['quote_id' => $quote->id], 'created_at' => $sentAt]);

        if ($status === 'expired') {
            $lifecycle->expireOverdue();
        } elseif (in_array($status, ['accepted', 'rejected'], true)) {
            $lifecycle->decide($quote->fresh(), $user, $status, $status === 'accepted' ? 'Aceptado por teléfono.' : 'El cliente eligió otra opción.');
            $quote->forceFill(['decided_at' => $sentAt->addDays(2)])->save();
        }
    }
}
