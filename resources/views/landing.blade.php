<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ config('app.name') }} — نظام سحابي لإدارة المبيعات والحسابات والمخزون والموظفين</title>
<meta name="description" content="نظام ERP عربي سحابي: فواتير إلكترونية متوافقة مع هيئة الزكاة، محاسبة بالقيد المزدوج، مخزون ومشتريات، رواتب وحضور، ونقطة بيع.">
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800;900&display=swap" rel="stylesheet">
<style>
  :root { --ink:#0f172a; --muted:#64748b; --brand:#0f766e; --brand2:#14b8a6; --soft:#f0fdfa; --line:#e2e8f0; --gold:#f59e0b; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: 'Tajawal', sans-serif; color: var(--ink); background: #fff; }
  a { text-decoration: none; color: inherit; }
  .wrap { max-width: 1160px; margin: 0 auto; padding: 0 20px; }
  nav { display: flex; align-items: center; justify-content: space-between; padding: 18px 0; }
  .logo { display: flex; align-items: center; gap: 10px; font-weight: 900; font-size: 22px; }
  .logo i { width: 38px; height: 38px; border-radius: 11px; background: linear-gradient(135deg, var(--brand), var(--brand2)); display: grid; place-items: center; color: #fff; font-style: normal; font-size: 20px; }
  .btn { display: inline-block; padding: 12px 22px; border-radius: 12px; font-weight: 700; }
  .btn.p { background: var(--brand); color: #fff; } .btn.g { border: 1.5px solid var(--line); }
  .hero { padding: 60px 0 40px; display: grid; grid-template-columns: 1.1fr .9fr; gap: 40px; align-items: center; }
  .hero h1 { font-size: 46px; line-height: 1.3; margin: 0 0 16px; font-weight: 900; }
  .hero h1 span { color: var(--brand); }
  .hero p { font-size: 19px; color: var(--muted); line-height: 1.9; margin: 0 0 26px; }
  .chips { display: flex; gap: 18px; margin-top: 22px; color: var(--muted); flex-wrap: wrap; }
  .chips b { color: var(--brand); }
  .mock { background: linear-gradient(160deg, #0f172a, #134e4a); border-radius: 26px; padding: 22px; color: #e2e8f0; box-shadow: 0 30px 60px -20px rgba(15,118,110,.45); }
  .mock .row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
  .mock .k { background: rgba(255,255,255,.07); border-radius: 14px; padding: 12px; }
  .mock .k small { color: #94a3b8; } .mock .k b { display: block; font-size: 20px; margin-top: 4px; }
  .bars { display: flex; align-items: flex-end; gap: 6px; height: 120px; margin-top: 16px; }
  .bars div { flex: 1; background: linear-gradient(to top, var(--brand2), #5eead4); border-radius: 6px 6px 2px 2px; }
  section { padding: 56px 0; }
  .t { text-align: center; margin-bottom: 34px; } .t h2 { font-size: 34px; margin: 0 0 8px; } .t p { color: var(--muted); margin: 0; font-size: 17px; }
  .mods { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
  .mod { border: 1px solid var(--line); border-radius: 18px; padding: 22px; transition: .2s; }
  .mod:hover { border-color: var(--brand2); transform: translateY(-3px); }
  .mod .ic { width: 46px; height: 46px; border-radius: 12px; background: var(--soft); display: grid; place-items: center; font-size: 22px; margin-bottom: 12px; }
  .mod h3 { margin: 0 0 6px; } .mod p { margin: 0; color: var(--muted); line-height: 1.8; }
  .zatca { background: var(--soft); border-radius: 26px; padding: 36px; display: grid; grid-template-columns: 1fr auto; gap: 24px; align-items: center; }
  .zatca h2 { margin: 0 0 8px; } .zatca p { margin: 0; color: var(--muted); line-height: 1.9; }
  .plans { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 18px; }
  .plan { border: 1px solid var(--line); border-radius: 22px; padding: 26px; }
  .plan.hot { border: 2px solid var(--brand); position: relative; }
  .plan.hot::before { content: 'الأكثر طلباً'; position: absolute; top: -13px; right: 22px; background: var(--gold); color: #fff; padding: 3px 12px; border-radius: 99px; font-size: 13px; }
  .price { font-size: 38px; font-weight: 900; margin: 10px 0; } .price small { font-size: 15px; color: var(--muted); font-weight: 500; }
  .plan ul { padding: 0; list-style: none; margin: 16px 0 22px; line-height: 2.1; } .plan li::before { content: '✓  '; color: var(--brand); font-weight: 800; }
  footer { border-top: 1px solid var(--line); padding: 26px 0; color: var(--muted); text-align: center; }
  @media (max-width: 860px) { .hero, .zatca { grid-template-columns: 1fr; } .mods { grid-template-columns: 1fr; } .hero h1 { font-size: 34px; } }
</style>
</head>
<body>
<div class="wrap">
  <nav>
    <div class="logo"><i>د</i> {{ config('app.name') }}</div>
    <div style="display:flex;gap:10px">
      <a class="btn g" href="/app">تسجيل الدخول</a>
      <a class="btn p" href="/app#/register">ابدأ التجربة المجانية</a>
    </div>
  </nav>

  <div class="hero">
    <div>
      <h1>كل حسابات منشأتك في <span>دفتر واحد</span></h1>
      <p>فواتير إلكترونية بباركود هيئة الزكاة، محاسبة تلقائية بالقيد المزدوج، مخزون ومشتريات، رواتب وحضور الموظفين، ونقطة بيع — من الجوال أو الكمبيوتر، وبالعربي.</p>
      <a class="btn p" href="/app#/register">جرّب مجاناً {{ config('app.trial_days') }} يوماً</a>
      <a class="btn g" href="#plans">الباقات</a>
      <div class="chips"><span><b>✓</b> بدون بطاقة ائتمان</span><span><b>✓</b> أندرويد و iOS والويب</span><span><b>✓</b> متعدد المستخدمين والصلاحيات</span></div>
    </div>
    <div class="mock">
      <div class="row">
        <div class="k"><small>مبيعات اليوم</small><b>12,480</b></div>
        <div class="k"><small>صافي ربح الشهر</small><b>38,900</b></div>
        <div class="k"><small>رصيد الصندوق</small><b>21,150</b></div>
      </div>
      <div class="bars">@foreach([30,45,38,60,52,70,64,80,72,90,85,100] as $h)<div style="height:{{ $h }}%"></div>@endforeach</div>
    </div>
  </div>
</div>

<section>
  <div class="wrap">
    <div class="t"><h2>وحدات متكاملة تعمل معاً</h2><p>كل عملية بيع أو شراء أو صرف تنعكس تلقائياً على المخزون والحسابات</p></div>
    <div class="mods">
      <div class="mod"><div class="ic">🧾</div><h3>المبيعات والفواتير</h3><p>فواتير ضريبية ومبسطة، عروض أسعار، إشعارات دائنة، تحصيل جزئي، وطباعة A4 وحرارية.</p></div>
      <div class="mod"><div class="ic">🛒</div><h3>نقطة البيع</h3><p>شاشة كاشير سريعة بالباركود، دفع نقدي أو شبكة، وإيصال حراري بالباركود الضريبي.</p></div>
      <div class="mod"><div class="ic">📒</div><h3>المحاسبة العامة</h3><p>دليل حسابات جاهز، قيود يومية، مصروفات، مراكز تكلفة، ميزان مراجعة، قائمة دخل وميزانية.</p></div>
      <div class="mod"><div class="ic">📦</div><h3>المخزون والمشتريات</h3><p>أصناف وخدمات، مستودعات متعددة، متوسط التكلفة، جرد وتسويات، تحويلات، أوامر وفواتير شراء.</p></div>
      <div class="mod"><div class="ic">👥</div><h3>الموارد البشرية</h3><p>ملفات الموظفين، الحضور والانصراف، الإجازات، السلف، ومسير رواتب يُرحَّل للحسابات.</p></div>
      <div class="mod"><div class="ic">🤝</div><h3>علاقات العملاء</h3><p>كشف حساب العميل، أعمار الديون، المواعيد، سجل المتابعة، ونقاط الولاء.</p></div>
    </div>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap">
    <div class="zatca">
      <div>
        <h2>جاهز للفوترة الإلكترونية</h2>
        <p>كل فاتورة تصدر برمز QR بصيغة TLV (اسم البائع، الرقم الضريبي، الوقت، الإجمالي، الضريبة) حسب متطلبات المرحلة الأولى، مع إقرار ضريبة القيمة المضافة جاهز للتقديم.</p>
      </div>
      <a class="btn p" href="/app#/register">ابدأ الآن</a>
    </div>
  </div>
</section>

<section id="plans">
  <div class="wrap">
    <div class="t"><h2>باقات تناسب حجم منشأتك</h2><p>ادفع شهرياً أو وفّر مع الاشتراك السنوي</p></div>
    <div class="plans">
      @foreach($plans as $i => $p)
      <div class="plan {{ $i === 1 ? 'hot' : '' }}">
        <h3 style="margin:0">{{ $p->name }}</h3>
        <div class="price">{{ (float) $p->price_monthly }} <small>ر.س / شهرياً</small></div>
        <small style="color:var(--muted)">أو {{ (float) $p->price_yearly }} ر.س سنوياً · حتى {{ $p->max_users }} مستخدمين</small>
        <ul>@foreach($p->features ?? [] as $f)<li>{{ $f }}</li>@endforeach</ul>
        <a class="btn {{ $i === 1 ? 'p' : 'g' }}" style="display:block;text-align:center" href="/app#/register">ابدأ مجاناً</a>
      </div>
      @endforeach
    </div>
  </div>
</section>

<footer>© {{ date('Y') }} {{ config('app.name') }} — جميع الحقوق محفوظة</footer>
</body>
</html>
