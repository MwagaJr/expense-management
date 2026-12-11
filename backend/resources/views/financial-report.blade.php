<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 22mm 16mm; }
    body { font: 10px 'DejaVu Sans', sans-serif; color: #16202e; }
    h1 { margin: 0; font-size: 18px; }
    .sub { margin: 4px 0 18px; color: #55606f; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; padding: 6px; border-bottom: 1.5px solid #16202e; font-size: 9px; }
    td { padding: 6px; border-bottom: .5px solid #dfe3e9; }
    tr { page-break-inside: avoid; }
    .num { text-align: right; white-space: nowrap; }
    .total td { font-weight: bold; border-top: 1.5px solid #16202e; border-bottom: 0; }
    .foot { margin-top: 18px; color: #55606f; font-size: 8px; }
</style>
</head>
<body>
<h1>{{ $report['title'] }}</h1>
<p class="sub">{{ $report['subtitle'] }} · amounts in {{ $report['currency'] }}</p>
<table>
    <thead><tr>@foreach ($report['columns'] as $c)<th class="{{ $c['type'] === 'text' ? '' : 'num' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($report['rows'] as $row)
        <tr>@foreach ($report['columns'] as $c)<td class="{{ $c['type'] === 'text' ? '' : 'num' }}">{{ $c['type'] === 'money' ? number_format((float) $row[$c['key']], 2) : $row[$c['key']] }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($report['columns']) }}">Nothing in this period.</td></tr>
    @endforelse
    @if ($report['rows'])
        <tr class="total">@foreach ($report['columns'] as $i => $c)<td class="{{ $c['type'] === 'text' ? '' : 'num' }}">{{ $i === 0 ? 'Total' : ($c['type'] === 'money' ? number_format((float) $report['totals'][$c['key']], 2) : $report['totals'][$c['key']]) }}</td>@endforeach</tr>
    @endif
    </tbody>
</table>
<p class="foot">Generated {{ now()->format('Y-m-d H:i') }} UTC</p>
</body>
</html>
