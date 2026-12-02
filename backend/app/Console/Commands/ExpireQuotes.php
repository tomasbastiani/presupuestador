<?php

namespace App\Console\Commands;

use App\Services\Quotes\QuoteLifecycle;
use Illuminate\Console\Command;

class ExpireQuotes extends Command
{
    protected $signature = 'quotes:expire';

    protected $description = 'Pasa a "vencido" los presupuestos enviados cuya validez terminó';

    public function handle(QuoteLifecycle $lifecycle): int
    {
        $count = $lifecycle->expireOverdue();
        $this->info("Presupuestos vencidos: {$count}");

        return self::SUCCESS;
    }
}
