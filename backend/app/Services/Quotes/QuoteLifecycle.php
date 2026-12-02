<?php

namespace App\Services\Quotes;

use App\Exceptions\BusinessException;
use App\Mail\QuoteMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\QuoteNote;
use App\Models\QuoteQuestion;
use App\Models\QuoteStatusHistory;
use App\Models\QuoteUnrecognized;
use App\Models\UsageEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Ciclo comercial: envío, aceptación/rechazo, versiones, duplicado y vencimiento.
 */
class QuoteLifecycle
{
    public function __construct(private QuoteService $quotes, private QuotePresenter $presenter, private QuotePdfService $pdf)
    {
    }

    /** Genera el PDF, lo envía por mail como adjunto y pasa a "sent". Bloqueado si hay líneas sin precio. */
    public function send(Quote $quote, User $user, string $email, ?string $message = null): Quote
    {
        if ($quote->status !== Quote::DRAFT) {
            throw new BusinessException('Solo se pueden enviar presupuestos en borrador.');
        }
        $quote->load('items.lines', 'assumptions');
        if ($quote->items->isEmpty()) {
            throw new BusinessException('El presupuesto no tiene partidas.');
        }
        $missing = collect($this->presenter->alerts($quote))->where('type', 'missing_price');
        if ($missing->isNotEmpty()) {
            throw new BusinessException('No se puede enviar: hay líneas sin precio cargado.', ['lines' => $missing->pluck('line_id')->values()]);
        }

        return DB::transaction(function () use ($quote, $user, $email, $message) {
            $company = Company::findOrFail($quote->company_id);
            $today = CarbonImmutable::today();
            $validUntil = $quote->valid_until && CarbonImmutable::parse($quote->valid_until)->gte($today)
                ? $quote->valid_until
                : $today->addDays($company->quote_validity_days)->toDateString();
            $quote->forceFill(['valid_until' => $validUntil, 'sent_at' => now()])->save();

            if ($quote->customer_id && ! $quote->customer?->email) {
                Customer::withoutGlobalScopes()->whereKey($quote->customer_id)->update(['email' => $email]);
            }

            $path = $this->pdf->store($quote->fresh());
            $this->quotes->changeStatus($quote, Quote::SENT, $user);
            Mail::to($email)->queue(new QuoteMail($quote->fresh(), $path, $message));
            QuoteNote::create(['quote_id' => $quote->id, 'user_id' => $user->id, 'body' => "Enviado por email a {$email}."]);
            UsageEvent::record(UsageEvent::QUOTE_SENT, ['quote_id' => $quote->id, 'total' => (string) $quote->total], $company->id);

            return $quote->fresh();
        });
    }

    public function decide(Quote $quote, User $user, string $status, ?string $note = null): Quote
    {
        if (! in_array($quote->status, [Quote::SENT, Quote::EXPIRED], true)) {
            throw new BusinessException('Solo se puede aceptar o rechazar un presupuesto enviado.');
        }

        return DB::transaction(function () use ($quote, $user, $status, $note) {
            $this->quotes->changeStatus($quote, $status, $user, ['decided_at' => now()]);
            if ($note) {
                QuoteNote::create(['quote_id' => $quote->id, 'user_id' => $user->id, 'body' => $note]);
            }
            if ($status === Quote::ACCEPTED) {
                UsageEvent::record(UsageEvent::QUOTE_ACCEPTED, ['quote_id' => $quote->id, 'total' => (string) $quote->total], $quote->company_id);
            }

            return $quote->fresh();
        });
    }

    /** Nueva versión (renegociación): mismo número, versión siguiente, en borrador. */
    public function newVersion(Quote $quote, User $user): Quote
    {
        $max = Quote::withoutGlobalScopes()->where('company_id', $quote->company_id)->where('number', $quote->number)->max('version');

        return $this->copy($quote, $user, [
            'number' => $quote->number,
            'version' => $max + 1,
            'parent_quote_id' => $quote->parent_quote_id ?? $quote->id,
        ]);
    }

    /** Copia como presupuesto nuevo (número nuevo, versión 1). */
    public function duplicate(Quote $quote, User $user): Quote
    {
        $company = Company::findOrFail($quote->company_id);

        return $this->copy($quote, $user, [
            'number' => $this->quotes->nextNumber($company, (int) now()->year),
            'version' => 1,
            'parent_quote_id' => null,
            'title' => $quote->title ? $quote->title.' (copia)' : null,
        ]);
    }

    private function copy(Quote $source, User $user, array $overrides): Quote
    {
        return DB::transaction(function () use ($source, $user, $overrides) {
            $company = Company::findOrFail($source->company_id);
            $source->load('items.lines', 'assumptions', 'unrecognized', 'questions');
            $today = CarbonImmutable::today();

            $attrs = collect($source->getAttributes())->except([
                'id', 'created_at', 'updated_at', 'sent_at', 'decided_at', 'generated_pdf_path', 'status',
            ])->all();
            $copy = new Quote(array_merge($attrs, [
                'status' => Quote::DRAFT,
                'valid_until' => $today->addDays($company->quote_validity_days)->toDateString(),
                'created_by' => $user->id,
                'assigned_user_id' => $user->id,
            ], $overrides));
            $copy->company_id = $source->company_id;
            $copy->save();

            $itemMap = [];
            foreach ($source->items as $item) {
                $newItem = $item->replicate(['quote_id']);
                $newItem->quote_id = $copy->id;
                $newItem->save();
                $itemMap[$item->id] = $newItem->id;
                foreach ($item->lines as $line) {
                    $newLine = $line->replicate(['quote_item_id']);
                    $newLine->quote_item_id = $newItem->id;
                    $newLine->save();
                }
            }
            foreach ($source->assumptions as $a) {
                $n = $a->replicate(['quote_id', 'quote_item_id']);
                $n->quote_id = $copy->id;
                $n->quote_item_id = $a->quote_item_id ? ($itemMap[$a->quote_item_id] ?? null) : null;
                $n->save();
            }
            foreach ($source->unrecognized as $u) {
                QuoteUnrecognized::create(['quote_id' => $copy->id, 'text' => $u->text, 'reason' => $u->reason, 'resolved' => $u->resolved]);
            }
            foreach ($source->questions as $q) {
                QuoteQuestion::create(['quote_id' => $copy->id, 'text' => $q->text, 'resolved' => $q->resolved]);
            }
            QuoteStatusHistory::create(['quote_id' => $copy->id, 'user_id' => $user->id, 'from_status' => null, 'to_status' => Quote::DRAFT]);
            QuoteNote::create(['quote_id' => $copy->id, 'user_id' => $user->id,
                'body' => ($overrides['version'] ?? 1) > 1 ? "Versión creada a partir de la v{$source->version}." : "Copia de {$source->number} v{$source->version}."]);
            UsageEvent::record(UsageEvent::QUOTE_CREATED, ['quote_id' => $copy->id, 'from_quote_id' => $source->id], $company->id);

            return $copy->fresh();
        });
    }

    /** Pasa a "expired" los presupuestos enviados cuya validez ya venció. */
    public function expireOverdue(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $count = 0;
        Quote::withoutGlobalScopes()->where('status', Quote::SENT)->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', $today->toDateString())
            ->each(function (Quote $quote) use (&$count) {
                $this->quotes->changeStatus($quote, Quote::EXPIRED, null);
                $count++;
            });

        return $count;
    }
}
