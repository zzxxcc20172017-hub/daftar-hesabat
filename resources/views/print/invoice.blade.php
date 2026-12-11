<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $inv->number }}</title>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<style>
  :root { --ink:#14213d; --muted:#6b7280; --line:#e5e7eb; --brand:#0f766e; }
  * { box-sizing: border-box; }
  body { font-family: 'Tajawal', sans-serif; color: var(--ink); margin: 0; background: #f3f4f6; }
  .page { width: 210mm; min-height: 297mm; margin: 16px auto; background: #fff; padding: 16mm 14mm; box-shadow: 0 2px 16px rgba(0,0,0,.08); }
  .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid var(--brand); padding-bottom: 12px; }
  .head h1 { margin: 0 0 4px; font-size: 22px; }
  .head .meta { color: var(--muted); font-size: 13px; line-height: 1.7; }
  .doc { text-align: left; }
  .doc .t { font-size: 24px; font-weight: 800; color: var(--brand); }
  .doc .en { font-size: 12px; color: var(--muted); }
  .grid { display: grid; grid-template-columns: 1fr 1fr auto; gap: 14px; margin: 16px 0; }
  .box { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; font-size: 13px; line-height: 1.8; }
  .box b { color: var(--muted); font-weight: 500; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th { background: var(--brand); color: #fff; padding: 8px 6px; font-weight: 500; }
  td { padding: 8px 6px; border-bottom: 1px solid var(--line); text-align: center; }
  td.d { text-align: right; }
  .totals { width: 320px; margin-right: auto; margin-top: 14px; font-size: 14px; }
  .totals div { display: flex; justify-content: space-between; padding: 6px 10px; }
  .totals .g { background: var(--ink); color: #fff; border-radius: 8px; font-weight: 800; font-size: 16px; }
  .foot { margin-top: 28px; color: var(--muted); font-size: 12px; border-top: 1px dashed var(--line); padding-top: 10px; white-space: pre-line; }
  .bar { width: 210mm; margin: 0 auto; text-align: left; }
  .bar button { font-family: inherit; background: var(--brand); color: #fff; border: 0; padding: 8px 18px; border-radius: 8px; cursor: pointer; }
  @media print { body { background: #fff; } .page { margin: 0; box-shadow: none; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar"><button onclick="window.print()">طباعة / حفظ PDF</button></div>
<div class="page">
  <div class="head">
    <div>
      @if($c->logo_path)<img src="{{ asset('storage/'.$c->logo_path) }}" style="height:54px;margin-bottom:6px" alt="">@endif
      <h1>{{ $c->name }}</h1>
      <div class="meta">
        @if($c->vat_number) الرقم الضريبي: {{ $c->vat_number }}<br>@endif
        @if($c->cr_number) السجل التجاري: {{ $c->cr_number }}<br>@endif
        {{ $c->city }} {{ $c->address }} @if($c->phone) — {{ $c->phone }} @endif
      </div>
    </div>
    <div class="doc">
      <div class="t">{{ $title }}</div>
      <div class="en">{{ $inv->type === 'credit_note' ? 'Credit Note' : ($inv->type === 'quote' ? 'Quotation' : ($inv->customer?->vat_number ? 'Tax Invoice' : 'Simplified Tax Invoice')) }}</div>
    </div>
  </div>

  <div class="grid">
    <div class="box">
      <b>رقم المستند:</b> {{ $inv->number }}<br>
      <b>التاريخ:</b> <span dir="ltr">{{ $inv->date->format('Y-m-d') }}</span><br>
      @if($inv->due_date)<b>الاستحقاق:</b> <span dir="ltr">{{ $inv->due_date->format('Y-m-d') }}</span><br>@endif
      @if($inv->issued_at)<b>وقت الإصدار:</b> <span dir="ltr">{{ $inv->issued_at->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</span>@endif
    </div>
    <div class="box">
      <b>العميل:</b> {{ $inv->customer?->name ?? 'عميل نقدي' }}<br>
      @if($inv->customer?->vat_number)<b>الرقم الضريبي:</b> {{ $inv->customer->vat_number }}<br>@endif
      @if($inv->customer?->phone)<b>الجوال:</b> {{ $inv->customer->phone }}<br>@endif
      @if($inv->customer?->address)<b>العنوان:</b> {{ $inv->customer->city }} {{ $inv->customer->address }}@endif
    </div>
    <div id="qr" style="width:118px;height:118px"></div>
  </div>

  <table>
    <thead><tr><th>#</th><th>الصنف / الخدمة</th><th>الكمية</th><th>سعر الوحدة</th><th>الخصم</th><th>الصافي</th><th>الضريبة</th><th>الإجمالي</th></tr></thead>
    <tbody>
    @foreach($inv->items as $i => $it)
      <tr>
        <td>{{ $i + 1 }}</td>
        <td class="d">{{ $it->description }}</td>
        <td>{{ rtrim(rtrim(number_format($it->qty, 3), '0'), '.') }}</td>
        <td>{{ number_format($it->unit_price, 2) }}</td>
        <td>{{ number_format($it->discount, 2) }}</td>
        <td>{{ number_format($it->total - $it->tax, 2) }}</td>
        <td>{{ number_format($it->tax, 2) }} <small>({{ (float) $it->tax_rate }}%)</small></td>
        <td><b>{{ number_format($it->total, 2) }}</b></td>
      </tr>
    @endforeach
    </tbody>
  </table>

  <div class="totals">
    <div><span>الإجمالي قبل الخصم</span><span>{{ number_format($inv->subtotal, 2) }}</span></div>
    @if($inv->discount > 0)<div><span>الخصم</span><span>- {{ number_format($inv->discount, 2) }}</span></div>@endif
    <div><span>الإجمالي الخاضع للضريبة</span><span>{{ number_format($inv->subtotal - $inv->discount, 2) }}</span></div>
    <div><span>ضريبة القيمة المضافة</span><span>{{ number_format($inv->tax, 2) }}</span></div>
    <div class="g"><span>الإجمالي شامل الضريبة</span><span>{{ number_format($inv->total, 2) }} {{ $c->currency === 'SAR' ? 'ر.س' : $c->currency }}</span></div>
    @if($inv->type === 'invoice' && $inv->paid > 0)
      <div><span>المدفوع</span><span>{{ number_format($inv->paid, 2) }}</span></div>
      <div><span>المتبقي</span><span>{{ number_format($inv->balance, 2) }}</span></div>
    @endif
  </div>

  @if($inv->notes)<div class="foot"><b>ملاحظات:</b> {{ $inv->notes }}</div>@endif
  @if($c->invoice_footer)<div class="foot">{{ $c->invoice_footer }}</div>@endif
</div>
@if($inv->qr)
<script>new QRCode(document.getElementById('qr'), { text: @json($inv->qr), width: 118, height: 118, correctLevel: QRCode.CorrectLevel.M });</script>
@endif
</body>
</html>
