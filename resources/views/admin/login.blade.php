@extends('admin.layout')
@section('title', 'دخول المدير')
@section('content')
<div class="card" style="max-width:380px;margin:60px auto">
  <h3 style="margin-top:0">دخول مدير المنصة</h3>
  <form method="post" action="{{ route('admin.login') }}" style="display:grid;gap:10px">
    @csrf
    <input name="email" type="email" placeholder="البريد الإلكتروني" value="{{ old('email') }}" required>
    <input name="password" type="password" placeholder="كلمة المرور" required>
    <button>دخول</button>
  </form>
</div>
@endsection
