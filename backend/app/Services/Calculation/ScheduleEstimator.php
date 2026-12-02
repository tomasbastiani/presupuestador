<?php

namespace App\Services\Calculation;

use App\Models\Trade;
use App\Support\Dec;
use Brick\Math\BigDecimal;

/**
 * Cronograma por rubro: días = ceil(horas_del_rubro / (cuadrilla × horas_por_día)).
 * Los rubros se ejecutan en secuencia según trade.sequence.
 */
class ScheduleEstimator
{
    /**
     * @param  array<int, BigDecimal|string>  $hoursByTrade  trade_id => horas
     * @return array{entries: array<int, array>, total_days: int}
     */
    public function estimate(array $hoursByTrade, string $workHoursPerDay): array
    {
        $trades = Trade::withoutGlobalScopes()->whereIn('id', array_keys($hoursByTrade))->get()
            ->sortBy(fn ($t) => sprintf('%06d-%s', $t->sequence, $t->name));

        $entries = [];
        $day = 0;
        foreach ($trades as $trade) {
            $hours = Dec::of($hoursByTrade[$trade->id]);
            if (! $hours->isPositive()) {
                continue;
            }
            $capacity = Dec::of(max(1, (int) $trade->default_crew_size))->multipliedBy(Dec::of($workHoursPerDay));
            $days = Dec::ceil(Dec::div($hours, $capacity))->toInt();
            $entries[] = [
                'trade_id' => $trade->id,
                'trade_code' => $trade->code,
                'trade_name' => $trade->name,
                'hours' => (string) Dec::qty($hours),
                'crew_size' => (int) $trade->default_crew_size,
                'days' => $days,
                'start_day' => $day + 1,
                'end_day' => $day + $days,
            ];
            $day += $days;
        }

        return ['entries' => $entries, 'total_days' => $day];
    }

    /** "Durlock: días 1–3 · Pintura: días 4–9" */
    public static function summary(array $entries): string
    {
        return implode(' · ', array_map(fn ($e) => $e['trade_name'].': '.($e['start_day'] === $e['end_day'] ? "día {$e['start_day']}" : "días {$e['start_day']}–{$e['end_day']}"), $entries));
    }
}
