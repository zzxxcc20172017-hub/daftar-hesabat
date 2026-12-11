@extends('admin.layout')
@section('content')
<div class="cards">
  <div class="card"><small>الشركات</small><div>{{ $stats['companies'] }}</div></div>
  <div class="card"><small>اشتراك مدفوع ساري</small><div>{{ $stats['active'] }}</div></div>
  <div class="card"><small>في الفترة التجريبية</small><div>{{ $stats['trial'] }}</div></div>
  <div class="card"><small>المستخدمون</small><div>{{ $stats['users'] }}</div></div>
  <div class="card"><small>إيراد الاشتراكات هذا الشهر</small><div>{{ number_format($stats['revenue_month'], 0) }}</div></div>
  <div class="card"><small>الفواتير في المنصة</small><div>{{ number_format($stats['invoices']) }}</div></div>
</div>

<form method="get" style="margin-bottom:12px" class="inline">
  <input name="q" value="{{ request('q') }}" placeholder="بحث باسم الشركة أو البريد">
  <button class="ghost">بحث</button>
</form>

<table>
  <thead><tr><th>الشركة</th><th>الباقة</th><th>المستخدمون</th><th>الحالة</th><th>ينتهي</th><th>تجديد الاشتراك</th><th></th></tr></thead>
  <tbody>
  @foreach($companies as $c)
    <tr>
      <td><b>{{ $c->name }}</b><br><small style="color:var(--muted)">{{ $c->email }} · {{ $c->phone }}</small></td>
      <td>{{ $c->plan?->name ?? '—' }}</td>
      <td>{{ $c->users_count }}</td>
      <td>
        @if($c->status === 'suspended')<span class="pill no">موقوفة</span>
        @elseif($c->isActive())<span class="pill {{ $c->status === 'trial' ? 'tr' : 'ok' }}">{{ $c->status === 'trial' ? 'تجريبية' : 'فعّالة' }}</span>
        @else<span class="pill no">منتهية</span>@endif
      </td>
      <td>{{ ($c->subscription_ends_at ?? $c->trial_ends_at)?->toDateString() }}<br><small style="color:var(--muted)">{{ $c->daysLeft() }} يوم</small></td>
      <td>
        <form method="post" action="{{ route('admin.renew', $c) }}" class="inline">
          @csrf
          <select name="plan_id">@foreach($plans as $p)<option value="{{ $p->id }}" @selected($p->id == $c->plan_id)>{{ $p->name }}</option>@endforeach</select>
          <input name="months" type="number" value="12" min="1" max="36" style="width:60px" title="أشهر">
          <input name="amount" type="number" step="0.01" placeholder="المبلغ" style="width:90px" required>
          <button>تجديد</button>
        </form>
      </td>
      <td><form method="post" action="{{ route('admin.toggle', $c) }}">@csrf<button class="ghost">{{ $c->status === 'suspended' ? 'تفعيل' : 'إيقاف' }}</button></form></td>
    </tr>
  @endforeach
  </tbody>
</table>
<div style="margin-top:12px">{{ $companies->links() }}</div>

<h2>الباقات</h2>
<div class="cards">
@foreach($plans as $p)
  <form class="card" method="post" action="{{ route('admin.plan', $p) }}" style="display:grid;gap:8px">
    @csrf
    <input name="name" value="{{ $p->name }}"> <input name="name_en" value="{{ $p->name_en }}">
    <label>شهري <input name="price_monthly" value="{{ $p->price_monthly }}" style="width:90px"></label>
    <label>سنوي <input name="price_yearly" value="{{ $p->price_yearly }}" style="width:90px"></label>
    <label>المستخدمون <input name="max_users" value="{{ $p->max_users }}" style="width:70px"></label>
    <input type="hidden" name="sort" value="{{ $p->sort }}">
    <textarea name="features" rows="5">{{ implode("\n", $p->features ?? []) }}</textarea>
    <label><input type="checkbox" name="active" value="1" @checked($p->active)> ظاهرة</label>
    <button>حفظ</button>
  </form>
@endforeach
  <form class="card" method="post" action="{{ route('admin.plan.new') }}" style="display:grid;gap:8px">
    @csrf
    <b>باقة جديدة</b>
    <input name="name" placeholder="الاسم" required> <input name="name_en" placeholder="Name">
    <input name="price_monthly" placeholder="السعر الشهري" required> <input name="price_yearly" placeholder="السعر السنوي" required>
    <input name="max_users" placeholder="عدد المستخدمين" required>
    <textarea name="features" rows="4" placeholder="ميزة في كل سطر"></textarea>
    <input type="hidden" name="active" value="1">
    <button>إضافة</button>
  </form>
</div>
@endsection
