<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $event->name }} · Bibs</title>
<style>
    @page { margin: 8mm; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { color: #0a0a0a; }
    .bib { page-break-after: always; height: 128mm; border: 1.5pt solid #0a0a0a; position: relative; }
    .bib:last-child { page-break-after: auto; }
    .top { background: #0a0a0a; color: #fff; padding: 6pt 12pt; font-size: 10pt; font-weight: bold; letter-spacing: 0.6pt; text-transform: uppercase; }
    .top .gold { color: #fcb913; }
    .stripe { height: 5mm; }
    .number { text-align: center; font-size: 150pt; font-weight: bold; line-height: 1; margin-top: 8mm; letter-spacing: -4pt; }
    .who { position: absolute; left: 0; right: 0; bottom: 6mm; text-align: center; }
    .who .name { font-size: 18pt; font-weight: bold; text-transform: uppercase; }
    .who .school { font-size: 11pt; color: #444; margin-top: 2pt; }
</style>
</head>
<body>
@foreach ($bibs as $bib)
    <div class="bib">
        <div class="top"><span class="gold">Ivinar Park</span> · {{ $event->name }}</div>
        <div class="stripe" style="background: {{ $bib['colour'] }}"></div>
        <div class="number">{{ $bib['bib'] }}</div>
        <div class="who">
            <div class="name">{{ $bib['name'] }}</div>
            <div class="school">{{ $bib['school'] }}</div>
        </div>
    </div>
@endforeach
</body>
</html>
