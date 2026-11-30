<!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Book direct') · La Plage Pondicherry</title>
<meta name="description" content="@yield('description', 'Book La Plage private Jacuzzi homestays in Pondicherry direct, with instant confirmation and a GST invoice.')">
<link rel="canonical" href="@yield('canonical', url()->current())">
@hasSection('noindex')<meta name="robots" content="noindex">@endif
<style>
:root{--ink:#0a0a0a;--mute:#5f6b76;--line:#e7e9ec;--bg:#fff;--soft:#f6f7f8;--accent:#e04f62;--accent2:#c93d51;--ok:#1d7a4f;--bad:#b42318}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
a{color:inherit}
header.top{position:sticky;top:0;z-index:5;background:rgba(160,166,172,.92);backdrop-filter:blur(6px);padding:10px max(5vw,16px);display:flex;justify-content:space-between;align-items:center;gap:12px}
header.top .brand img{height:52px;width:52px;border-radius:50%;background:#fff;object-fit:contain;padding:4px;display:block}
header.top nav{display:flex;gap:4px;flex-wrap:wrap}
header.top nav a{color:#fff;text-decoration:none;font-weight:600;font-size:15px;padding:8px 12px;border-radius:99px}
header.top nav a:hover{background:rgba(255,255,255,.18)}
main{max-width:1180px;margin:0 auto;padding:22px max(4vw,16px) 64px}
h1,h2{line-height:1.2;margin:0 0 .4em}
h1{font-size:clamp(24px,3.4vw,32px)}h2{font-size:20px}
.searchbar{background:var(--soft);border-radius:16px;padding:12px;display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;align-items:end;margin:12px 0 22px}
label{display:block;font-size:13px;color:var(--mute);margin-bottom:4px}
input,select,textarea{width:100%;font:16px system-ui,sans-serif;padding:11px 12px;border:1px solid #d6dbe0;border-radius:12px;background:#fff;color:var(--ink)}
input:focus,select:focus,textarea:focus,button:focus-visible,a:focus-visible{outline:3px solid #f3b3bc;outline-offset:1px}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:0 22px;border-radius:99px;border:0;background:var(--accent);color:#fff;font:600 16px system-ui,sans-serif;text-decoration:none;cursor:pointer;white-space:nowrap}
.btn:hover{background:var(--accent2)}.btn.gold{background:var(--accent)}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px;margin:0 0 16px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:22px}
.tile{text-decoration:none;display:block}
.tile .ph{aspect-ratio:1/1;border-radius:16px;overflow:hidden;background:var(--soft)}
.tile .ph img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .3s}
.tile:hover .ph img{transform:scale(1.03)}
.tile h2{font-size:16px;margin:10px 0 2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gallery{display:grid;grid-template-columns:2fr 1fr 1fr;grid-template-rows:repeat(2,minmax(0,200px));gap:8px;border-radius:16px;overflow:hidden;margin:14px 0 22px}
.gallery img{width:100%;height:100%;object-fit:cover;display:block}
.gallery img:first-child{grid-row:span 2}
.stay{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:32px;align-items:start}
.stay aside{position:sticky;top:90px}
.amen{columns:2;padding:0;list-style:none;margin:0}.amen li{padding:4px 0;break-inside:avoid}
.offer{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;border-top:1px solid var(--line);padding:12px 0}
.price{font:700 22px system-ui,sans-serif;white-space:nowrap}
.mute{color:var(--mute);font-size:14px}
.tag{display:inline-block;font-size:12px;padding:3px 9px;border-radius:99px;background:var(--soft);color:var(--ink)}
.err{background:#fdecea;color:var(--bad);border-radius:12px;padding:10px 14px;margin:0 0 14px}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
table.sum{width:100%;border-collapse:collapse}table.sum td{padding:6px 0;border-bottom:1px solid var(--line)}table.sum td:last-child{text-align:right;white-space:nowrap}
.desc{white-space:pre-line}
.wa{margin-top:28px;font-size:15px}
@media(max-width:800px){.stay{grid-template-columns:minmax(0,1fr)}.stay aside{position:static}.gallery{grid-template-columns:1fr 1fr;grid-template-rows:200px 120px}.gallery img:first-child{grid-column:span 2;grid-row:auto}.gallery img:nth-child(n+4){display:none}.amen{columns:1}}
</style>
@stack('head')
</head>
<body>
<header class="top"><a class="brand" href="https://laplage.in/" aria-label="La Plage home"><img src="https://laplage.in/assets/0e4f34776_903e9daa586caf4c2378740b291c63f240c2b5123a18078e061ec27f52f5cf76.jpg" alt="La Plage"></a>
<nav><a href="https://laplage.in/">Home</a><a href="{{ route('book') }}">Rooms</a><a href="https://wa.me/918925510099">WhatsApp</a></nav></header>
<main>
@if ($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
@yield('content')
<p class="wa mute">Questions? WhatsApp us at <a href="https://wa.me/918925510099">+91 89255 10099</a>.</p>
</main>
</body>
</html>
