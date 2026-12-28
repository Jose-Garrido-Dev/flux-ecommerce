@php use App\Domain\Finance\Reports\ReportWriter; $types = array_values($columns); @endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 28px 28px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
    h1 { font-size: 15px; margin: 0 0 2px; }
    .meta { color: #6b7280; margin-bottom: 4px; }
    .desc { color: #374151; margin: 6px 0 10px; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #eef2ff; text-align: left; padding: 4px 5px; border-bottom: 1px solid #c7d2fe; }
    td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
    .num { text-align: right; white-space: nowrap; }
    tr.total td { font-weight: bold; border-top: 1px solid #6b7280; background: #f9fafb; }
    .note { margin-top: 10px; color: #92400e; }
    footer { position: fixed; bottom: -24px; left: 0; right: 0; color: #9ca3af; font-size: 8px; }
</style>
</head>
<body>
<footer>{{ $store }} · {{ $title }} · generado el {{ $generatedAt }}</footer>
<h1>{{ $title }}</h1>
<div class="meta">{{ $store }} · {{ $period ? 'Período: '.$period : 'Fecha: '.$generatedAt }}</div>
<div class="desc">{{ $description }}</div>
@if ($rows === [])
    <p>No hay datos para este período.</p>
@else
<table>
    <thead><tr>@foreach ($columns as $header => $type)<th class="{{ in_array($type, ['int', 'money', 'percent']) ? 'num' : '' }}">{{ $header }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($rows as $row)
        <tr>@foreach ($types as $i => $type)<td class="{{ in_array($type, ['int', 'money', 'percent']) ? 'num' : '' }}">{{ ReportWriter::display($row[$i] ?? null, $type) }}</td>@endforeach</tr>
    @endforeach
    @if ($totals)
        <tr class="total">@foreach ($types as $i => $type)<td class="{{ in_array($type, ['int', 'money', 'percent']) ? 'num' : '' }}">{{ $i === 0 ? 'Total' : ($totals[$i] === null ? '' : ReportWriter::display($totals[$i], $type)) }}</td>@endforeach</tr>
    @endif
    </tbody>
</table>
@endif
@if ($truncated)
    <p class="note">El PDF muestra las primeras {{ number_format($maxRows, 0, ',', '.') }} filas. Para el informe completo, expórtalo en Excel o CSV.</p>
@endif
</body>
</html>
