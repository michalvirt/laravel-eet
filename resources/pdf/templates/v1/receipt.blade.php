<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 8pt; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #111; }
        h1 { font-size: 12pt; margin: 0 0 4pt; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2pt 0; vertical-align: top; }
        .right { text-align: right; }
        .total { font-size: 12pt; font-weight: bold; }
        .qr { text-align: center; }
    </style>
</head>
<body>
    <h1>{{ $data['supplier']['name'] }}</h1>
    <div>IČO {{ $data['supplier']['ico'] }}</div>
    @if(!empty($data['supplier']['dic']))<div>DIČ {{ $data['supplier']['dic'] }}</div>@endif
    <div>{{ $data['supplier']['street'] }}, {{ $data['supplier']['zip'] }} {{ $data['supplier']['city'] }}</div>
    @if(!empty($data['supplier']['registry_note']))<div>{{ $data['supplier']['registry_note'] }}</div>@endif
    <div>{{ $data['supplier']['is_vat_payer'] ? 'Plátce DPH' : 'Neplátce DPH' }}</div>
    @php($local = fn (string $moment) => \Carbon\CarbonImmutable::parse($moment)->timezone('Europe/Prague')->format('j. n. Y H:i'))
    <p>Doklad {{ $data['document_number'] }}<br>{{ $local($data['issued_at']) }}</p>
    @if(!empty($data['sold_at']))<div>Prodej uskutečněn {{ $local($data['sold_at']) }} (zapsáno dodatečně)</div>@endif
    <table>
        @foreach($data['lines'] as $line)
            <tr>
                <td>{{ $line['name'] }}<br>{{ $line['quantity'] }} {{ $line['unit'] }}</td>
                <td class="right">{{ $line['total_with_vat'] }} Kč</td>
            </tr>
        @endforeach
    </table>
    @if($data['supplier']['is_vat_payer'])
        @foreach($data['breakdown'] as $row)
            <div>Sazba {{ $row['rate'] }} %: základ {{ $row['base'] }}, DPH {{ $row['vat'] }}</div>
        @endforeach
    @endif
    <p class="total">K úhradě {{ $data['totals']['due'] }} Kč</p>
    @if(!empty($data['customer']['name']))
        <p>Odběratel: {{ $data['customer']['name'] }}<br>{{ $data['customer']['address'] }}</p>
    @endif
    @if(!empty($data['include_qr']))
        <p>QR platba, VS {{ $data['payment']['variable_symbol'] }}</p>
        <div class="qr"><img src="{{ $data['qr_image'] }}" alt="Platební QR kód" width="120" height="120"></div>
    @elseif(!empty($data['payment']['withheld']))
        <p>{{ $data['payment']['withheld'] }}</p>
    @endif
    @if(!empty($data['footer']))<p>{{ $data['footer'] }}</p>@endif
</body>
</html>
