@php
    $issuer = $invoice['issuer'];
    $buyer = $invoice['buyer'];
    $totals = $invoice['totals'];
    $money = fn ($value) => number_format((float) $value, 2, '.', ',');
    $ivaValues = array_values(array_filter($totals['taxes'], fn ($t) => $t['code'] === '2' && (float) $t['value'] > 0));
    $otherTaxes = array_values(array_filter($totals['taxes'], fn ($t) => $t['code'] !== '2'));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>RIDE factura {{ $document->number }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e8dfd2; color: #111; font: 11px/1.35 Arial, Helvetica, sans-serif; }
        .toolbar { position: sticky; top: 0; z-index: 1; display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; padding: 10px; background: #fffdf9; border-bottom: 1px solid #e7ddcf; }
        .toolbar a, .toolbar button { font: 600 13px Arial, sans-serif; padding: 9px 14px; border-radius: 10px; border: 1px solid #e2d6c6; background: #fff; color: #2b2622; text-decoration: none; cursor: pointer; }
        .toolbar .primary { background: #e4532c; border-color: #e4532c; color: #fff; }
        .sheet { width: 210mm; max-width: 100%; min-height: 297mm; margin: 16px auto; padding: 10mm; background: #fff; box-shadow: 0 2px 16px rgba(0,0,0,.12); }
        .top { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .box { border: 1px solid #000; border-radius: 6px; padding: 8px; }
        .logo { height: 70px; display: grid; place-items: center; font-weight: bold; color: #c00; font-size: 14px; letter-spacing: .5px; margin-bottom: 8px; }
        .issuer-name { font-size: 13px; font-weight: bold; margin: 0 0 2px; }
        .row { display: flex; gap: 6px; margin-top: 4px; }
        .row b { white-space: nowrap; }
        .doc-title { font-size: 15px; font-weight: bold; margin: 6px 0 2px; }
        .mono { font-family: "Courier New", monospace; word-break: break-all; }
        .barcode { margin-top: 6px; }
        .barcode svg { display: block; }
        .buyer { margin-top: 8px; display: grid; grid-template-columns: 1fr 1fr; gap: 2px 16px; }
        table { width: 100%; border-collapse: collapse; }
        .detail { margin-top: 8px; }
        .detail th, .detail td { border: 1px solid #000; padding: 3px 4px; vertical-align: top; }
        .detail th { background: #f1f1f1; font-size: 10px; }
        .num { text-align: right; white-space: nowrap; }
        .bottom { margin-top: 8px; display: grid; grid-template-columns: 1fr 260px; gap: 8px; align-items: start; }
        .totals td { border: 1px solid #000; padding: 3px 4px; }
        .totals tr:last-child td { font-weight: bold; font-size: 12px; }
        .pay th, .pay td { border: 1px solid #000; padding: 3px 4px; }
        .pay th { background: #f1f1f1; }
        h3 { font-size: 11px; margin: 0 0 4px; }
        .note { margin-top: 10px; color: #666; font-size: 9px; text-align: center; }
        @media (max-width: 640px) {
            .sheet { padding: 4mm; margin: 0; box-shadow: none; }
            .top, .bottom, .buyer { grid-template-columns: 1fr; }
            .detail { font-size: 10px; }
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <nav class="toolbar">
        <a href="{{ route('expenses.show', $document->expense_id) }}">← Volver al gasto</a>
        <button type="button" class="primary" onclick="window.print()">Imprimir / Guardar PDF</button>
        <a href="{{ route('expenses.xml', $document->expense_id) }}">Descargar XML</a>
    </nav>

    <main class="sheet">
        <section class="top">
            <div>
                <div class="box logo">{{ $issuer['trade_name'] ?? 'NO TIENE LOGO' }}</div>
                <div class="box">
                    <p class="issuer-name">{{ $issuer['name'] }}</p>
                    @if ($issuer['trade_name'])
                        <div>{{ $issuer['trade_name'] }}</div>
                    @endif
                    <div class="row"><b>Dirección Matriz:</b> <span>{{ $issuer['main_address'] }}</span></div>
                    @if ($issuer['establishment_address'])
                        <div class="row"><b>Dirección Sucursal:</b> <span>{{ $issuer['establishment_address'] }}</span></div>
                    @endif
                    @if ($issuer['special_taxpayer'])
                        <div class="row"><b>Contribuyente Especial Nro:</b> <span>{{ $issuer['special_taxpayer'] }}</span></div>
                    @endif
                    @if ($issuer['keeps_accounting'])
                        <div class="row"><b>OBLIGADO A LLEVAR CONTABILIDAD:</b> <span>{{ $issuer['keeps_accounting'] }}</span></div>
                    @endif
                    @if ($issuer['regime'])
                        <div class="row"><b>{{ $issuer['regime'] }}</b></div>
                    @endif
                    @if ($issuer['withholding_agent'])
                        <div class="row"><b>Agente de Retención Resolución No.:</b> <span>{{ $issuer['withholding_agent'] }}</span></div>
                    @endif
                </div>
            </div>

            <div class="box">
                <div class="row"><b>R.U.C.:</b> <span>{{ $issuer['ruc'] }}</span></div>
                <p class="doc-title">FACTURA</p>
                <div class="row"><b>No.</b> <span>{{ $invoice['document']['number'] }}</span></div>
                <div style="margin-top:6px"><b>NÚMERO DE AUTORIZACIÓN</b></div>
                <div class="mono">{{ $document->authorization_number }}</div>
                <div class="row"><b>FECHA Y HORA DE AUTORIZACIÓN:</b> <span>{{ $document->authorized_at }}</span></div>
                <div class="row"><b>AMBIENTE:</b> <span>{{ $invoice['environment'] }}</span></div>
                <div class="row"><b>EMISIÓN:</b> <span>{{ $invoice['emission'] }}</span></div>
                <div style="margin-top:6px"><b>CLAVE DE ACCESO</b></div>
                <div class="barcode">{!! $barcode !!}</div>
                <div class="mono" style="text-align:center;font-size:10px">{{ $document->access_key }}</div>
            </div>
        </section>

        <section class="box buyer">
            <div class="row"><b>Razón Social / Nombres y Apellidos:</b> <span>{{ $buyer['name'] }}</span></div>
            <div class="row"><b>Identificación:</b> <span>{{ $buyer['identification'] }}</span></div>
            <div class="row"><b>Fecha Emisión:</b> <span>{{ $invoice['document']['issue_date'] ? \Carbon\CarbonImmutable::parse($invoice['document']['issue_date'])->format('d/m/Y') : '' }}</span></div>
            @if ($invoice['document']['guide'])
                <div class="row"><b>Guía de Remisión:</b> <span>{{ $invoice['document']['guide'] }}</span></div>
            @endif
            @if ($buyer['address'])
                <div class="row"><b>Dirección:</b> <span>{{ $buyer['address'] }}</span></div>
            @endif
        </section>

        <table class="detail">
            <thead>
                <tr>
                    <th>Cod. Principal</th>
                    <th>Cod. Auxiliar</th>
                    <th>Cant.</th>
                    <th>Descripción</th>
                    <th>Precio Unitario</th>
                    <th>Descuento</th>
                    <th>Precio Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice['items'] as $item)
                    <tr>
                        <td>{{ $item['code'] }}</td>
                        <td>{{ $item['auxiliary_code'] }}</td>
                        <td class="num">{{ $item['quantity'] }}</td>
                        <td>{{ $item['description'] }}</td>
                        <td class="num">{{ $item['unit_price'] }}</td>
                        <td class="num">{{ $money($item['discount']) }}</td>
                        <td class="num">{{ $money($item['subtotal']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <section class="bottom">
            <div>
                @if (count($invoice['additional_info']))
                    <div class="box">
                        <h3>Información Adicional</h3>
                        @foreach ($invoice['additional_info'] as $field)
                            <div class="row"><b>{{ $field['name'] }}:</b> <span>{{ $field['value'] }}</span></div>
                        @endforeach
                    </div>
                @endif

                @if (count($invoice['payments']))
                    <table class="pay" style="margin-top:8px">
                        <thead><tr><th>Forma de pago</th><th>Valor</th><th>Plazo</th><th>Tiempo</th></tr></thead>
                        <tbody>
                            @foreach ($invoice['payments'] as $payment)
                                <tr>
                                    <td>{{ $payment['code'] }} - {{ mb_strtoupper($payment['label']) }}</td>
                                    <td class="num">{{ $money($payment['amount']) }}</td>
                                    <td class="num">{{ $payment['term'] }}</td>
                                    <td>{{ $payment['term_unit'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            <table class="totals">
                @foreach ($subtotals as $line)
                    <tr><td>{{ $line['label'] }}</td><td class="num">{{ $money($line['value']) }}</td></tr>
                @endforeach
                <tr><td>SUBTOTAL SIN IMPUESTOS</td><td class="num">{{ $money($totals['subtotal']) }}</td></tr>
                <tr><td>TOTAL DESCUENTO</td><td class="num">{{ $money($totals['discount']) }}</td></tr>
                @foreach ($otherTaxes as $tax)
                    <tr><td>{{ $tax['label'] }}</td><td class="num">{{ $money($tax['value']) }}</td></tr>
                @endforeach
                @forelse ($ivaValues as $tax)
                    <tr><td>{{ mb_strtoupper($tax['label']) }}</td><td class="num">{{ $money($tax['value']) }}</td></tr>
                @empty
                    <tr><td>IVA</td><td class="num">0.00</td></tr>
                @endforelse
                <tr><td>PROPINA</td><td class="num">{{ $money($totals['tip']) }}</td></tr>
                <tr><td>VALOR TOTAL</td><td class="num">{{ $money($totals['total']) }}</td></tr>
            </table>
        </section>

        <p class="note">Representación impresa generada por «Mis gastos» a partir del XML autorizado por el SRI. Verifica su validez en srienlinea.sri.gob.ec con la clave de acceso.</p>
    </main>
</body>
</html>
