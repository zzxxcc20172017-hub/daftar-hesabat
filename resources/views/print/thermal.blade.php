<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $inv->number }}</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<style>
  @page { size: 80mm auto; margin: 0; }
  body { font-family: Tahoma, Arial, sans-serif; width: 76mm; margin: 0 auto; padding: 3mm; font-size: 12px; color: #000; }
  .c { text-align: center; }
  h2 { margin: 2px 0; font-size: 15px; }
  hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
  table { width: 100%; border-collapse: collapse; }
  td { padding: 2px 0; vertical-align: top; }
  .r { text-align: left; }
  .tot td { font-weight: bold; font-size: 14px; }
  #qr { display: flex; justify-content: center; margin-top: 6px; }
  button { width: 100%; padding: 8px; margin-bottom: 8px; }
  @media print { button { display: none; } }
</style>
</head>
<body>
<button onclick="window.print()">طباعة</button>
<div class="c">
  <h2>{{ $c->name }}</h2>
  @if($c->vat_number)<div>الرقم الضريبي: {{ $c->vat_number }}</div>@endif
  <div>{{ $c->city }} {{ $c->phone }}</div>
  <hr>
  <b>{{ $title }}</b><br>
  {{ $inv->number }} — {{ ($inv->issued_at ?? $inv->created_at)->timezone(config('app.timezone'))->format('Y-m-d H:i') }}
  @if($inv->customer && $inv->customer->code !== 'C-000000')<br>العميل: {{ $inv->customer->name }}@endif
</div>
<hr>
<table>
@foreach($inv->items as $it)
  <tr><td colspan="2">{{ $it->description }}</td></tr>
  <tr><td>{{ (float) $it->qty }} × {{ number_format($it->unit_price, 2) }}</td><td class="r">{{ number_format($it->total, 2) }}</td></tr>
@endforeach
</table>
<hr>
<table>
  <tr><td>الإجمالي قبل الضريبة</td><td class="r">{{ number_format($inv->subtotal - $inv->discount, 2) }}</td></tr>
  <tr><td>ضريبة القيمة المضافة</td><td class="r">{{ number_format($inv->tax, 2) }}</td></tr>
  <tr class="tot"><td>الإجمالي</td><td class="r">{{ number_format($inv->total, 2) }}</td></tr>
  @if($inv->paid > 0)<tr><td>المدفوع</td><td class="r">{{ number_format($inv->paid, 2) }}</td></tr>@endif
</table>
<div id="qr"></div>
<div class="c" style="margin-top:6px">{{ $c->invoice_footer ?: 'شكراً لزيارتكم' }}</div>
@if($inv->qr)
<script>new QRCode(document.getElementById('qr'), { text: @json($inv->qr), width: 120, height: 120 });</script>
@endif
</body>
</html>
