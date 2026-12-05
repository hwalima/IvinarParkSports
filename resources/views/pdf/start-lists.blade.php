<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $event->name }} · Start lists</title>
<style>
    @page { margin: 18mm 14mm 16mm; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { color: #0a0a0a; font-size: 10pt; }
    header.page { position: fixed; top: -12mm; left: 0; right: 0; height: 8mm; border-bottom: 1.5pt solid #fcb913; font-size: 8pt; color: #555; }
    header.page .brand { font-weight: bold; color: #0a0a0a; letter-spacing: 0.5pt; text-transform: uppercase; }
    footer.page { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #777; }
    .sheet { page-break-after: always; }
    .sheet:last-child { page-break-after: auto; }
    .band { background: #0a0a0a; color: #fff; padding: 9pt 12pt; }
    .band .round { color: #fcb913; font-size: 8.5pt; font-weight: bold; letter-spacing: 1pt; text-transform: uppercase; }
    .band h1 { margin: 2pt 0 0; font-size: 18pt; text-transform: uppercase; letter-spacing: 0.5pt; }
    .meta { margin: 6pt 0 10pt; color: #444; font-size: 9pt; }
    .meta span { margin-right: 14pt; }
    .qualify { background: #fff7dd; border-left: 3pt solid #fcb913; padding: 5pt 8pt; margin-bottom: 10pt; font-size: 8.5pt; }
    h2 { font-size: 11pt; margin: 12pt 0 4pt; text-transform: uppercase; letter-spacing: 0.5pt; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.6pt; color: #666; border-bottom: 1pt solid #0a0a0a; padding: 4pt 6pt; }
    td { padding: 6pt; border-bottom: 0.5pt solid #ddd; vertical-align: middle; }
    td.slot { width: 12mm; font-size: 14pt; font-weight: bold; text-align: center; background: #f4f4f4; }
    td.bib { width: 16mm; font-weight: bold; }
    td.name { font-weight: bold; }
    td.seed { width: 22mm; text-align: right; color: #444; }
    td.result { width: 26mm; border-left: 0.5pt solid #ddd; }
    tr.withdrawn td { color: #999; text-decoration: line-through; }
</style>
</head>
<body>
<header class="page">
    <span class="brand">Ivinar Park Sports Arena</span> · {{ $event->name }}
</header>
<footer class="page">Printed {{ $printedAt }} · ARENA</footer>

@foreach ($sheets as $sheet)
    <section class="sheet">
        <div class="band">
            <div class="round">{{ $sheet['round'] }}</div>
            <h1>{{ $sheet['title'] }}</h1>
        </div>
        <div class="meta">
            @if ($sheet['when'])<span><strong>When:</strong> {{ $sheet['when'] }}</span>@endif
            @if ($sheet['session'])<span><strong>Session:</strong> {{ $sheet['session'] }}</span>@endif
            @if ($sheet['space'])<span><strong>Where:</strong> {{ $sheet['space'] }}</span>@endif
        </div>
        @if ($sheet['qualify'])
            <div class="qualify">{{ $sheet['qualify'] }}</div>
        @endif

        @foreach ($sheet['units'] as $unit)
            @if (count($sheet['units']) > 1 || $sheet['mode'] !== 'flights')
                <h2>{{ $unit['label'] }}</h2>
            @endif
            <table>
                <thead>
                    <tr>
                        <th>{{ $sheet['mode'] === 'lanes' ? 'Lane' : 'Order' }}</th>
                        <th>Bib</th>
                        <th>Name</th>
                        <th>School</th>
                        <th style="text-align:right">Seed</th>
                        <th>Result</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($unit['rows'] as $row)
                        <tr class="{{ $row['withdrawn'] ? 'withdrawn' : '' }}">
                            <td class="slot">{{ $row['slot'] }}</td>
                            <td class="bib">{{ $row['bib'] ?? '—' }}</td>
                            <td class="name">{{ $row['name'] }}</td>
                            <td>{{ $row['school'] }}</td>
                            <td class="seed">{{ $row['seed'] ?? '' }}</td>
                            <td class="result"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    </section>
@endforeach
</body>
</html>
