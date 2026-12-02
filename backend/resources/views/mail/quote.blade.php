<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color: #222; line-height: 1.5;">
<p>Hola{{ $quote->customer ? ' '.$quote->customer->name : '' }}:</p>
@if($customMessage)
    <p>{!! nl2br(e($customMessage)) !!}</p>
@else
    <p>Te enviamos adjunto el presupuesto <strong>{{ $quote->number }}</strong>@if($quote->title) por «{{ $quote->title }}»@endif.</p>
@endif
<p>Total: <strong>{{ \App\Support\Dec::ars($quote->total) }}</strong> (IVA incluido).
@if($quote->valid_until) Los precios son válidos hasta el {{ \Carbon\Carbon::parse($quote->valid_until)->format('d/m/Y') }}.@endif</p>
<p>Ante cualquier consulta, respondé este correo.</p>
<p>Saludos,<br>{{ $company->name }}@if($company->phone)<br>{{ $company->phone }}@endif</p>
</body>
</html>
