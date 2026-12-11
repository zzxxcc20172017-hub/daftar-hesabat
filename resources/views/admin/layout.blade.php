<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'لوحة المنصة') — {{ config('app.name') }}</title>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
<style>
  :root { --bg:#0b1220; --card:#111a2e; --line:#1f2a44; --ink:#e6ebf5; --muted:#8a96b2; --brand:#14b8a6; --warn:#f59e0b; --bad:#ef4444; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: 'Tajawal', sans-serif; background: var(--bg); color: var(--ink); }
  a { color: var(--brand); text-decoration: none; }
  header { display: flex; justify-content: space-between; align-items: center; padding: 14px 24px; border-bottom: 1px solid var(--line); }
  header b { font-size: 20px; }
  main { padding: 24px; max-width: 1280px; margin: 0 auto; }
  .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 20px; }
  .card { background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 16px; }
  .card small { color: var(--muted); } .card div { font-size: 26px; font-weight: 800; margin-top: 4px; }
  table { width: 100%; border-collapse: collapse; background: var(--card); border-radius: 14px; overflow: hidden; }
  th, td { padding: 10px 12px; border-bottom: 1px solid var(--line); text-align: right; font-size: 14px; vertical-align: middle; }
  th { color: var(--muted); font-weight: 500; }
  input, select, textarea { font-family: inherit; background: #0d1527; color: var(--ink); border: 1px solid var(--line); border-radius: 8px; padding: 7px 9px; }
  button { font-family: inherit; background: var(--brand); color: #04201d; border: 0; border-radius: 8px; padding: 7px 14px; font-weight: 700; cursor: pointer; }
  button.ghost { background: transparent; color: var(--muted); border: 1px solid var(--line); }
  .pill { padding: 3px 10px; border-radius: 99px; font-size: 12px; }
  .ok { background: #064e3b; color: #6ee7b7; } .tr { background: #422006; color: #fcd34d; } .no { background: #450a0a; color: #fca5a5; }
  .flash { background: #064e3b; padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }
  form.inline { display: inline-flex; gap: 6px; align-items: center; flex-wrap: wrap; }
  h2 { margin: 28px 0 12px; }
</style>
</head>
<body>
<header>
  <b>{{ config('app.name') }} — لوحة المنصة</b>
  @auth <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="ghost">خروج</button></form> @endauth
</header>
<main>
  @if(session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
  @if($errors->any())<div class="flash" style="background:#450a0a">{{ $errors->first() }}</div>@endif
  @yield('content')
</main>
</body>
</html>
