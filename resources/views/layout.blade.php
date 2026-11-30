<!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Book direct') · La Plage Pondicherry</title>
<meta name="description" content="@yield('description', 'Book La Plage private Jacuzzi homestays in Pondicherry direct, with instant confirmation and a GST invoice.')">
<link rel="canonical" href="@yield('canonical', url()->current())">
@hasSection('noindex')<meta name="robots" content="noindex">@endif
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{--navy:#0b2236;--navy2:#123552;--gold:#d9b25b;--ink:#13202b;--mute:#5b6b78;--line:#e3e8ec;--bg:#f7f5f0;--ok:#1d7a4f;--bad:#b42318}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 Inter,system-ui,sans-serif}
a{color:inherit}
header.top{background:var(--navy);color:#fff;padding:14px max(5vw,16px);display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
header.top .brand{font:700 24px "Playfair Display",serif;color:var(--gold);text-decoration:none}
header.top nav a{color:#dfe7ee;text-decoration:none;margin-left:16px;font-size:15px}
main{max-width:1100px;margin:0 auto;padding:24px max(4vw,16px) 64px}
h1,h2{font-family:"Playfair Display",serif;line-height:1.15;margin:0 0 .4em}
h1{font-size:clamp(26px,4vw,38px)}h2{font-size:22px}
.searchbar{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;align-items:end;margin:12px 0 24px}
label{display:block;font-size:13px;color:var(--mute);margin-bottom:4px}
input,select,textarea{width:100%;font:16px Inter,sans-serif;padding:11px 12px;border:1px solid #cdd6dd;border-radius:10px;background:#fff;color:var(--ink)}
input:focus,select:focus,textarea:focus,button:focus-visible,a:focus-visible{outline:3px solid var(--gold);outline-offset:1px}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:0 20px;border-radius:10px;border:0;background:var(--navy);color:#fff;font:600 16px Inter,sans-serif;text-decoration:none;cursor:pointer}
.btn.gold{background:var(--gold);color:var(--navy)}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px;margin:0 0 16px}
.stay{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.4fr);gap:18px}
.offer{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;border-top:1px solid var(--line);padding:12px 0}
.price{font:700 22px Inter,sans-serif;white-space:nowrap}
.mute{color:var(--mute);font-size:14px}
.tag{display:inline-block;font-size:12px;padding:2px 8px;border-radius:99px;background:#eef3f6;color:var(--navy2)}
.err{background:#fdecea;color:var(--bad);border-radius:10px;padding:10px 14px;margin:0 0 14px}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
table.sum{width:100%;border-collapse:collapse}table.sum td{padding:6px 0;border-bottom:1px solid var(--line)}table.sum td:last-child{text-align:right;white-space:nowrap}
.wa{margin-top:28px;font-size:15px}
@media(max-width:700px){.stay{grid-template-columns:minmax(0,1fr)}}
</style>
@stack('head')
</head>
<body>
<header class="top"><a class="brand" href="https://laplage.in/">La Plage</a>
<nav><a href="{{ route('book') }}">Book direct</a><a href="https://laplage.in/rooms">Rooms</a><a href="https://wa.me/918925510099">WhatsApp</a></nav></header>
<main>
@if ($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
@yield('content')
<p class="wa mute">Questions? WhatsApp us at <a href="https://wa.me/918925510099">+91 89255 10099</a>.</p>
</main>
</body>
</html>
