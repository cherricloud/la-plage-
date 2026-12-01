<!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title', 'Front desk') · La Plage PMS</title>
<style>
:root{--navy:#0b2236;--navy2:#123552;--gold:#d9b25b;--ink:#13202b;--mute:#5b6b78;--line:#e3e8ec;--bg:#f4f6f8;--ok:#1d7a4f;--okbg:#e7f5ee;--bad:#b42318;--badbg:#fdecea;--warn:#8a5a00;--warnbg:#fff4dc}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
a{color:var(--navy2)}
header.bar{background:var(--navy);color:#fff;display:flex;align-items:center;gap:14px;flex-wrap:wrap;padding:10px max(3vw,14px)}
header.bar .brand{font-weight:700;color:var(--gold);text-decoration:none;font-size:18px}
header.bar nav{display:flex;gap:4px;flex-wrap:wrap}
header.bar nav a{color:#dfe7ee;text-decoration:none;padding:8px 12px;border-radius:8px}
header.bar nav a.on,header.bar nav a:hover{background:var(--navy2);color:#fff}
header.bar .right{margin-left:auto;display:flex;gap:10px;align-items:center}
header.bar select{width:auto;background:var(--navy2);color:#fff;border-color:#2c4c69}
main{max-width:1280px;margin:0 auto;padding:20px max(3vw,14px) 60px}
h1{font-size:24px;margin:0 0 14px}h2{font-size:18px;margin:0 0 10px}
.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:16px;margin:0 0 16px}
.cols{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:0 0 16px}
.stat{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 14px}.stat b{display:block;font-size:26px}
label{display:block;font-size:13px;color:var(--mute);margin-bottom:3px}
input,select,textarea{width:100%;font:15px system-ui,sans-serif;padding:9px 10px;border:1px solid #cdd6dd;border-radius:8px;background:#fff;color:var(--ink)}
input:focus,select:focus,textarea:focus,button:focus-visible,a:focus-visible{outline:3px solid var(--gold);outline-offset:1px}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:0 16px;border-radius:8px;border:0;background:var(--navy);color:#fff;font:600 15px system-ui,sans-serif;text-decoration:none;cursor:pointer;white-space:nowrap}
.btn.gold{background:var(--gold);color:var(--navy)}.btn.ghost{background:#fff;color:var(--navy);border:1px solid #cdd6dd}.btn.red{background:var(--bad)}
.btn.sm{min-height:32px;padding:0 10px;font-size:13px}
.row{display:flex;gap:10px;flex-wrap:wrap;align-items:end}.row>div{flex:1 1 140px}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;align-items:end}
table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:8px;border-bottom:1px solid var(--line);vertical-align:top}th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--mute);font-weight:600}
td.n,th.n{text-align:right;white-space:nowrap}
.scroll{overflow-x:auto}
.mute{color:var(--mute);font-size:13px}
.pill{display:inline-block;font-size:12px;padding:2px 8px;border-radius:99px;background:#eef3f6;color:var(--navy2);white-space:nowrap}
.pill.confirmed{background:#e8f0fe;color:#1a4fb5}.pill.checked_in{background:var(--okbg);color:var(--ok)}.pill.checked_out{background:#eee;color:#555}
.pill.cancelled,.pill.no_show{background:var(--badbg);color:var(--bad)}.pill.hold{background:var(--warnbg);color:var(--warn)}
.pill.clean,.pill.inspected{background:var(--okbg);color:var(--ok)}.pill.dirty{background:var(--warnbg);color:var(--warn)}.pill.out_of_order{background:var(--badbg);color:var(--bad)}
.flash{border-radius:10px;padding:10px 14px;margin:0 0 14px}.flash.ok{background:var(--okbg);color:var(--ok)}.flash.bad{background:var(--badbg);color:var(--bad)}
.empty{color:var(--mute);padding:10px 0}
details summary{cursor:pointer;font-weight:600;padding:4px 0}
@media print{header.bar,.noprint{display:none}body{background:#fff}.card{border:0}}
</style>
</head>
<body>
@auth
@isset($property)
<header class="bar">
  <a class="brand" href="{{ route('staff.home') }}">La Plage PMS</a>
  <nav>
    <a href="{{ route('staff.today', $property) }}" @class(['on' => request()->routeIs('staff.today')])>Today</a>
    <a href="{{ route('staff.reservations', $property) }}" @class(['on' => request()->routeIs('staff.reservation*', 'staff.new')])>Reservations</a>
    <a href="{{ route('staff.calendar', $property) }}" @class(['on' => request()->routeIs('staff.calendar')])>Rates &amp; availability</a>
    @if(auth()->user()->canAt('housekeeping', $property->id))
    <a href="{{ route('staff.housekeeping', $property) }}" @class(['on' => request()->routeIs('staff.housekeeping')])>Housekeeping</a>
    @endif
    @if(auth()->user()->canAt('channels', $property->id))
    <a href="{{ route('staff.channels', $property) }}" @class(['on' => request()->routeIs('staff.channels')])>Channels (OTAs)</a>
    @endif
  </nav>
  <div class="right">
    @php($mine = \App\Models\Property::whereIn('id', auth()->user()->propertyIds())->orderBy('name')->get(['id','name']))
    @if($mine->count() > 1)
    <label for="prop" style="position:absolute;left:-9999px">Property</label>
    <select id="prop" onchange="location.href=this.value">
      @foreach($mine as $p)
      <option value="{{ route('staff.today', $p) }}" @selected($p->id === $property->id)>{{ $p->name }}</option>
      @endforeach
    </select>
    @endif
    @if(auth()->user()->is_owner)<a class="btn sm ghost" href="{{ route('staff.settings') }}">Settings</a>@endif
    <form method="post" action="{{ route('logout') }}">@csrf<button class="btn sm ghost">Sign out</button></form>
  </div>
</header>
@endisset
@endauth
<main>
@if (session('ok'))<div class="flash ok" role="status">{{ session('ok') }}</div>@endif
@if ($errors->any())<div class="flash bad" role="alert">{{ $errors->first() }}</div>@endif
@yield('content')
</main>
</body>
</html>
