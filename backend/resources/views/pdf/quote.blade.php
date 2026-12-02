<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Presupuesto {{ $quote->number }}</title>
<style>
    @page { margin: 28px 34px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #222; }
    .header { border-bottom: 3px solid {{ $color }}; padding-bottom: 10px; margin-bottom: 14px; }
    .header table { width: 100%; }
    .logo { max-height: 60px; max-width: 180px; }
    .company-name { font-size: 18px; font-weight: bold; color: {{ $color }}; }
    .muted { color: #666; }
    .title { font-size: 16px; font-weight: bold; margin: 0; }
    .box { border: 1px solid #ddd; padding: 8px 10px; border-radius: 4px; }
    h2 { font-size: 12px; color: {{ $color }}; border-bottom: 1px solid #e5e5e5; padding-bottom: 3px; margin: 16px 0 6px; text-transform: uppercase; }
    table.items { width: 100%; border-collapse: collapse; }
    table.items th { background: {{ $color }}; color: #fff; text-align: left; padding: 5px 6px; font-size: 10px; }
    table.items td { padding: 5px 6px; border-bottom: 1px solid #eee; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .detail { font-size: 9.5px; color: #555; margin-top: 3px; }
    .detail td { padding: 1px 4px 1px 0; border: none; }
    table.totals { width: 45%; margin-left: 55%; border-collapse: collapse; margin-top: 8px; }
    table.totals td { padding: 4px 6px; }
    table.totals .grand td { font-size: 14px; font-weight: bold; border-top: 2px solid {{ $color }}; color: {{ $color }}; }
    ul { margin: 4px 0 0 14px; padding: 0; }
    li { margin-bottom: 2px; }
    .footer { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 8.5px; color: #888; text-align: center; }
</style>
</head>
<body>
<div class="footer">{{ $company->name }} @if($company->phone) · {{ $company->phone }} @endif @if($company->email) · {{ $company->email }} @endif — Presupuesto {{ $quote->number }} v{{ $quote->version }}</div>

<div class="header">
    <table>
        <tr>
            <td style="width: 60%;">
                @if($logo)<img src="{{ $logo }}" class="logo" alt="logo"><br>@endif
                <span class="company-name">{{ $company->name }}</span><br>
                <span class="muted">
                    @if($company->cuit) CUIT {{ $company->cuit }}<br>@endif
                    @if($company->address){{ $company->address }}<br>@endif
                    @if($company->phone)Tel. {{ $company->phone }}@endif @if($company->email) · {{ $company->email }}@endif
                </span>
            </td>
            <td style="width: 40%; text-align: right;">
                <p class="title">PRESUPUESTO</p>
                N.º <strong>{{ $quote->number }}</strong> · versión {{ $quote->version }}<br>
                Fecha: {{ $date }}<br>
                @if($valid_until)Válido hasta: <strong>{{ $valid_until }}</strong>@endif
            </td>
        </tr>
    </table>
</div>

<div class="box">
    <strong>Cliente:</strong> {{ $customer?->name ?? '—' }}
    @if($customer?->cuit) · CUIT {{ $customer->cuit }} @endif
    @if($customer?->address)<br><span class="muted">{{ $customer->address }}</span>@endif
    @if($customer?->phone || $customer?->email)<br><span class="muted">{{ $customer?->phone }} @if($customer?->phone && $customer?->email) · @endif {{ $customer?->email }}</span>@endif
    @if($quote->title)<br><strong>Obra:</strong> {{ $quote->title }}@endif
</div>

<h2>Detalle de los trabajos</h2>
<table class="items">
    <thead>
        <tr><th style="width: 5%;">#</th><th>Descripción</th><th class="num" style="width: 14%;">Cantidad</th><th class="num" style="width: 18%;">Importe</th></tr>
    </thead>
    <tbody>
    @foreach($items as $i => $item)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>
                {{ $item['description'] }}
                @if($detailed && (count($item['materials']) || count($item['labor']) || count($item['other'])))
                    <table class="detail">
                        @foreach($item['materials'] as $m)<tr><td>• {{ $m['description'] }}</td><td class="num">{{ $m['quantity'] }}</td></tr>@endforeach
                        @foreach($item['labor'] as $m)<tr><td>• Mano de obra: {{ $m['description'] }}</td><td class="num">{{ $m['quantity'] }}</td></tr>@endforeach
                        @foreach($item['other'] as $m)<tr><td>• {{ $m['description'] }}</td><td class="num">{{ $m['quantity'] }}</td></tr>@endforeach
                    </table>
                @endif
            </td>
            <td class="num">{{ $item['quantity'] }} {{ $item['unit'] }}</td>
            <td class="num">{{ $item['price'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal neto</td><td class="num">{{ $net }}</td></tr>
    <tr><td>IVA {{ $iva_pct }} %</td><td class="num">{{ $iva }}</td></tr>
    <tr class="grand"><td>TOTAL</td><td class="num">{{ $total }}</td></tr>
</table>

@if(count($schedule))
    <h2>Cronograma estimado</h2>
    <p>Plazo estimado: <strong>{{ $estimated_days }} día(s) hábil(es)</strong>.
        @foreach($schedule as $s){{ $s['trade_name'] }}: {{ $s['start_day'] === $s['end_day'] ? 'día '.$s['start_day'] : 'días '.$s['start_day'].'–'.$s['end_day'] }}@if(! $loop->last) · @endif @endforeach
    </p>
@endif

@if($technical_notes)
    <h2>Notas técnicas</h2>
    <p>{!! nl2br(e($technical_notes)) !!}</p>
@endif

<h2>Condiciones y supuestos de este presupuesto</h2>
<ul>
    @foreach($assumptions as $a)<li>{{ $a }}</li>@endforeach
    @if($company->general_conditions_text)<li>{!! nl2br(e($company->general_conditions_text)) !!}</li>@endif
    @if($company->payment_terms_text)<li><strong>Forma de pago:</strong> {!! nl2br(e($company->payment_terms_text)) !!}</li>@endif
    @if($valid_until)<li>Precios válidos hasta el {{ $valid_until }}.</li>@endif
</ul>
</body>
</html>
