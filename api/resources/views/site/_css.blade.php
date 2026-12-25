{{-- W7: shared styles for academy sites and the platform landing page. System fonts only; no downloads. --}}
@php $layout = $layout ?? 'bold'; @endphp {{-- WT-1: $lean leaves out the older designs' home-page styles on a themed home page, so it stays light --}}
<style>
:root{--p:{{ $p1 }};--a:{{ $acc }};--n:{{ $nav }};--ink:#1A2532;--ink2:#4A5868;--paper:#fff;--mist:#EEF2F6;--line:#D6DDE5;--r:6px;--rl:10px;
--hd:Bahnschrift,"DIN Alternate","DIN Next","sans-serif-condensed","Roboto Condensed","Arial Narrow",system-ui,sans-serif;--bd:system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif}
@if ($layout === 'warm'):root{--mist:color-mix(in srgb,var(--p) 7%,#fff);--r:12px;--rl:20px}@endif
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%;scroll-behavior:smooth}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
body{margin:0;font:17px/1.6 var(--bd);color:var(--ink);background:var(--paper)}
a{color:var(--p)}img{max-width:100%;height:auto;display:block}
:focus-visible{outline:3px solid var(--a);outline-offset:2px}
h1,h2,h3{font-family:var(--hd);font-weight:700;line-height:1.12;letter-spacing:-.01em;margin:0}
h1{font-size:clamp(34px,5.6vw,54px)}h2{font-size:clamp(27px,3.4vw,38px)}h3{font-size:21px}
p{margin:0}.w{max-width:1120px;margin:0 auto;padding:0 24px}
.lead{font-size:19px;color:var(--ink2);max-width:58ch}
.btn{display:inline-flex;align-items:center;gap:8px;min-height:48px;padding:0 22px;border-radius:var(--r);font:600 16px/1 var(--bd);text-decoration:none;border:2px solid transparent;cursor:pointer;white-space:nowrap}
.btn-a{background:var(--a);color:#fff}.btn-a:hover{filter:brightness(1.07)}
.btn-o{border-color:currentColor;color:inherit;background:transparent}.btn-o:hover{background:rgba(127,127,127,.12)}
.btn-p{background:var(--p);color:#fff}
.btn-sm{min-height:40px;padding:0 16px;font-size:15px}
/* header */
.top{position:sticky;top:0;z-index:20;background:var(--paper);border-bottom:1px solid var(--line)}
.top .w{display:flex;align-items:center;gap:20px;min-height:68px}
.brand{display:flex;align-items:center;gap:12px;color:var(--ink);text-decoration:none;font:700 20px/1.1 var(--hd)}
.brand img{height:40px;width:auto}
.mono{width:38px;height:38px;border-radius:var(--r);display:grid;place-items:center;background:var(--p);color:#fff;font:700 17px var(--hd)}
.nav{margin-left:auto;display:flex;align-items:center;gap:22px}
.nav a{white-space:nowrap;color:var(--ink2);text-decoration:none;font-weight:500;font-size:15px}.nav a:hover{color:var(--ink)}
.nav .btn{color:#fff}
@media(max-width:820px){.nav .hide-s{display:none}.nav{gap:14px}}
@media(max-width:420px){.brand{font-size:17px;gap:10px}.brand img{height:32px}.mono{width:32px;height:32px;font-size:14px}.top .w{gap:10px}}
@unless ($lean ?? false)
/* hero */
.hero{padding:72px 0 80px;position:relative;overflow:hidden}
.hero .w{display:grid;gap:48px;align-items:center}
@media(min-width:900px){.hero .w{grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr)}}
.hero h1{max-width:16ch}.hero .lead{margin-top:20px}
.cta{display:flex;flex-wrap:wrap;gap:12px;margin-top:32px}
.hero-page{background:color-mix(in srgb,var(--p) 8%,#fff)}
.hero-bold{background:var(--n);color:#fff}.hero-bold .lead{color:rgba(255,255,255,.82)}
.hero-clean{background:var(--paper)}.hero-clean .stage{background:var(--mist)}
.hero-warm{background:color-mix(in srgb,var(--p) 9%,#fff)}
.stage{position:relative;min-height:380px;border-radius:var(--rl);display:grid;place-items:center;padding:28px}
.hero-bold .stage{background:color-mix(in srgb,var(--p) 55%,var(--n))}
.hero-warm .stage{background:color-mix(in srgb,var(--p) 16%,#fff)}
.photo{border-radius:var(--rl);overflow:hidden;width:100%;aspect-ratio:4/3;object-fit:cover}
.car{position:relative;width:min(100%,420px);--dot:color-mix(in srgb,currentColor 30%,transparent);--dot-on:currentColor}
.car .slides{display:grid}.car .sl{grid-area:1/1;align-self:center}
.car .sl-k{font-size:13.5px;opacity:.8;margin-bottom:2px}.car .sl-t{font:700 24px/1.2 var(--hd);margin-bottom:2px}.car .sl-s{font-size:14px;opacity:.85;margin-bottom:12px}
.car .sl-a{display:flex;flex-wrap:wrap;gap:6px 18px}.car .sl-more{opacity:.85}
.car .sl-link{display:inline-block;margin-top:14px;font-weight:600;font-size:14.5px;color:inherit;text-decoration:underline;text-underline-offset:3px}
.car .dots{display:flex;gap:6px;justify-content:center;margin-top:18px}.car .dots i{display:block;height:8px;width:8px;border-radius:8px;background:var(--dot)}
.car:hover .sl,.car:hover .dots i,.car:focus-within .sl,.car:focus-within .dots i{animation-play-state:paused}
.hero-bold .car{color:#fff}
@media(prefers-reduced-motion:reduce){.car .sl,.car .dots i{animation:none!important}.car .sl:not(:first-child){display:none}.car .dots{display:none}}
.over{position:absolute;right:-8px;bottom:-24px;width:min(78%,320px)}
/* job card */
.job{background:#fff;color:var(--ink);border-radius:var(--r);box-shadow:0 1px 0 var(--line),0 14px 30px -18px rgba(16,24,40,.45);padding:18px 20px 16px 26px;border:1px solid var(--line);position:relative;text-align:left}
.job:before{content:"";position:absolute;left:0;top:0;bottom:0;width:7px;background:var(--p);border-radius:var(--r) 0 0 var(--r)}
.job .jh{display:flex;justify-content:space-between;gap:12px;font:600 13px/1.2 var(--hd);color:var(--ink2);letter-spacing:.02em}
.job .jh b{color:var(--p);font-weight:700}
.job h3{font-size:20px;margin:10px 0 6px}
.job p{font-size:14.5px;color:var(--ink2);line-height:1.5}
.job .jf{display:flex;justify-content:space-between;align-items:center;margin-top:14px;padding-top:12px;border-top:1px dashed var(--line);font-size:13.5px;color:var(--ink2)}
.kit{display:inline-flex;align-items:center;gap:6px;font-weight:600;color:var(--ink)}
.kit svg{color:var(--a)}
/* facts */
.facts{border-bottom:1px solid var(--line);background:var(--paper)}
.facts .w{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr))}
.fact{padding:26px 24px 26px 0}.fact+.fact{padding-left:24px;border-left:1px solid var(--line)}
.fact b{display:block;font:700 32px/1 var(--hd);color:var(--ink)}.fact span{display:block;margin-top:6px;font-size:14.5px;color:var(--ink2)}
@media(max-width:640px){.facts .w{grid-template-columns:1fr 1fr}.fact,.fact+.fact{padding:20px 12px 20px 0;border-left:0}.fact:nth-child(even){padding-left:16px;border-left:1px solid var(--line)}.fact:nth-child(n+3){border-top:1px solid var(--line)}.fact b{font-size:28px}}
@media(max-width:560px){.stage{min-height:0;padding:20px}.hero{padding:48px 0 56px}.sec{padding:64px 0}}
@endunless
/* sections */
.sec{padding:88px 0}.sec-mist{background:var(--mist)}
.head{max-width:660px;margin-bottom:40px}.head .lead{margin-top:12px;font-size:18px}
/* programme rows */
.rows{border-top:1px solid var(--line)}
.row{display:grid;gap:20px 40px;padding:30px 0;border-bottom:1px solid var(--line);align-items:start}
@media(min-width:900px){.row{grid-template-columns:minmax(0,1.3fr) minmax(0,1fr) auto}}
.row .acts{display:flex;flex-direction:column;gap:8px;align-items:stretch}@media(max-width:899px){.row .acts{flex-direction:row;flex-wrap:wrap}}
.row h3{font-size:24px}.row p{margin-top:8px;color:var(--ink2)}
dl.meta{display:grid;grid-template-columns:auto 1fr;gap:6px 16px;margin:0;font-size:15px}
dl.meta dt{color:var(--ink2)}dl.meta dd{margin:0;font-weight:600}
@unless ($lean ?? false)
/* steps */
.steps{display:grid;gap:32px;counter-reset:s;list-style:none;margin:0;padding:0}
@media(min-width:800px){.steps{grid-template-columns:repeat(3,1fr)}.steps.four{grid-template-columns:repeat(4,1fr)}}
.steps li{border-top:3px solid var(--p);padding-top:20px}
.steps li:before{counter-increment:s;content:counter(s);display:block;font:700 44px/1 var(--hd);color:var(--p);margin-bottom:14px}
.steps h3{margin-bottom:8px}.steps p{color:var(--ink2)}
@endunless
/* grids */
.jobs{display:grid;gap:22px;grid-template-columns:repeat(auto-fill,minmax(290px,1fr))}
.split{display:grid;gap:40px 64px}@media(min-width:900px){.split{grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr)}}
.ticks{list-style:none;margin:0;padding:0;display:grid;gap:22px}
.ticks li{display:grid;grid-template-columns:28px 1fr;gap:14px}
.ticks svg{color:var(--p);margin-top:2px}.ticks b{display:block;font:700 19px/1.3 var(--hd)}.ticks p{color:var(--ink2);margin-top:4px}
@unless ($lean ?? false)
/* platform programme list */
.plist{display:grid;gap:0 48px;border-top:1px solid var(--line)}@media(min-width:800px){.plist{grid-template-columns:1fr 1fr}}
.pitem{display:flex;justify-content:space-between;gap:16px;padding:16px 0;border-bottom:1px solid var(--line);font-weight:600}
.pitem .pc{font-weight:400;color:var(--ink2);font-size:15px;white-space:nowrap;display:flex;gap:16px;align-items:center}
.pitem .ptry{font-weight:600;color:var(--p);text-underline-offset:3px}
/* faq */
details{border-bottom:1px solid var(--line)}details:first-of-type{border-top:1px solid var(--line)}
summary{list-style:none;cursor:pointer;padding:20px 40px 20px 0;font-weight:600;position:relative}
summary::-webkit-details-marker{display:none}
summary:after{content:"+";position:absolute;right:6px;top:14px;font:400 28px/1 var(--hd);color:var(--p)}
details[open] summary:after{content:"\2212"}
details p{padding:0 0 22px;color:var(--ink2);max-width:62ch}
.help{display:flex;flex-wrap:wrap;gap:10px;margin-top:24px}
/* band */
.band{background:var(--p);color:#fff;padding:56px 0}
.band .w{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:24px}
.band p{color:rgba(255,255,255,.86);margin-top:8px}
@endunless
/* footer */
.foot{background:var(--n);color:rgba(255,255,255,.78);padding:64px 0 28px;font-size:15px}
.foot a{color:#fff;text-decoration:none}.foot a:hover{text-decoration:underline}
.cols{display:grid;gap:32px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr))}
.foot h3{color:#fff;font-size:17px;margin-bottom:12px}.foot ul{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.foot .brand{color:#fff;margin-bottom:12px}
.base{margin-top:48px;padding-top:22px;border-top:1px solid rgba(255,255,255,.16);display:flex;flex-wrap:wrap;gap:12px 24px;justify-content:space-between;align-items:center}
.lang{display:flex;gap:14px;flex-wrap:wrap}.lang a[aria-current]{text-decoration:underline}
.mcs{font-weight:600}
.wa{position:fixed;right:18px;bottom:18px;z-index:30;display:inline-flex;align-items:center;gap:8px;background:#1F9D55;color:#fff;border-radius:999px;padding:12px 18px;font-weight:600;text-decoration:none;box-shadow:0 8px 20px -8px rgba(0,0,0,.45)}
@media(max-width:560px){.wa span{display:none}.wa{padding:14px}}
@unless ($lean ?? false)
/* forms */
.form{max-width:680px}.f{display:grid;gap:6px;margin-bottom:18px}
label{font-weight:600;font-size:15px}
input,select{font:inherit;min-height:48px;padding:10px 12px;border:1px solid #AEB8C4;border-radius:var(--r);width:100%;background:#fff;color:var(--ink)}
input:focus,select:focus{border-color:var(--p);outline:2px solid color-mix(in srgb,var(--p) 30%,transparent)}
.row2{display:grid;gap:0 18px}@media(min-width:640px){.row2{grid-template-columns:1fr 1fr}}
.err{color:#B42318;font-size:14px}.bad input,.bad select{border-color:#B42318}
/* OB-11 (Varad #14, #15): a field shows what is wrong as soon as the applicant leaves it; a pressed button greys and says it is working. */
.need{display:none;color:#B42318;font-size:14px}.f input:user-invalid,.f select:user-invalid{border-color:#B42318}.f:has(:user-invalid) .need{display:block}
.ap-kept{display:block;color:#0E7C66;font-size:14px;font-weight:600}.go-busy{display:none}.ap-go:focus:not(:focus-visible) .go-idle,.ap-go:active .go-idle{display:none}.ap-go:focus:not(:focus-visible) .go-busy,.ap-go:active .go-busy{display:inline}.ap-go:focus:not(:focus-visible),.ap-go:active{filter:grayscale(1);opacity:.7;cursor:progress}
.alert{background:#FEF3F2;border:1px solid #FECDCA;color:#B42318;padding:14px;border-radius:var(--r);margin-bottom:20px}
.check{display:flex;gap:12px;align-items:flex-start;font-weight:400}.check input{width:22px;min-height:22px;height:22px;flex:none;margin-top:3px}
.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.pv{background:#FFF4CC;color:#6B4E00;text-align:center;padding:6px;font-size:14px}
.back{display:inline-block;margin-bottom:20px;font-weight:600;text-decoration:none}
/* apply (20 Dec 2026): branded panel, step bar, grouped form */
.ap{background:var(--mist);padding:40px 0 72px}
.ap-grid{display:grid;gap:24px;align-items:start}@media(min-width:960px){.ap-grid{grid-template-columns:minmax(0,.8fr) minmax(0,1.4fr);gap:32px}}
.ap-side{background:var(--n);color:#fff;border-radius:var(--rl);padding:28px;position:relative;overflow:hidden}
@media(min-width:960px){.ap-side{position:sticky;top:88px;padding:36px}}
.ap-side::after{content:"";position:absolute;right:-70px;bottom:-70px;width:180px;height:180px;border-radius:50%;background:var(--a);opacity:.14;pointer-events:none}.ap-side>*{position:relative;z-index:1}
.ap-kicker{color:var(--a);font-weight:700;font-size:14px;letter-spacing:.02em}
.ap-prog{font-size:clamp(26px,3.4vw,36px);margin-top:6px;color:#fff}
.ap-sum{margin-top:12px;color:rgba(255,255,255,.8);font-size:16px}
.ap-points{list-style:none;padding:0;margin:22px 0 0;display:grid;gap:12px}
.ap-points li{position:relative;padding-left:30px;color:rgba(255,255,255,.92);font-size:16px}
.ap-points li::before{content:"";position:absolute;left:0;top:5px;width:16px;height:16px;border-radius:50%;border:4px solid var(--a)}
.ap-contact{margin-top:24px;padding-top:18px;border-top:1px solid rgba(255,255,255,.16);display:grid;gap:4px;font-size:15px}
.ap-contact a{color:#fff;text-decoration:none;opacity:.9}
@media(max-width:959px){.ap-side{padding:22px}.ap-sum,.ap-points,.ap-contact{display:none}.ap-prog{font-size:24px}}
.ap-opening{display:flex;flex-direction:column;gap:2px;border:1.5px solid var(--p);background:color-mix(in srgb,var(--p) 7%,#fff);border-radius:14px;padding:12px 14px;margin:0 0 16px}.ap-opening span{color:var(--ink2);font-size:14px}.ap-fixed{margin:4px 0 0;padding:11px 14px;border-radius:12px;background:#f3f4f6;font-weight:600}
.ap-card{background:#fff;border:1px solid var(--line);border-radius:var(--rl);padding:22px 18px;box-shadow:0 18px 40px -28px rgba(13,18,48,.35)}
@media(min-width:640px){.ap-card{padding:36px 40px}}
.ap-steps{list-style:none;margin:0 0 24px;padding:0;display:flex;gap:8px;flex-wrap:wrap}
.ap-steps li{display:flex;align-items:center;gap:8px;font-size:14px;font-weight:600;color:var(--ink2);padding:6px 12px 6px 6px;border-radius:999px;background:var(--mist)}
.ap-steps span{display:inline-grid;place-items:center;width:24px;height:24px;border-radius:50%;background:#fff;border:1px solid var(--line);font-size:13px}
.ap-steps .now{background:color-mix(in srgb,var(--p) 12%,#fff);color:var(--p)}.ap-steps .now span{background:var(--p);border-color:var(--p);color:#fff}
.ap-steps .done span{background:#0B7A5C;border-color:#0B7A5C;color:#fff}
.ap-title{font-size:clamp(26px,3vw,32px)}.ap-lead{color:var(--ink2);margin:8px 0 22px}
.ap-group{border:0;padding:0;margin:0 0 8px}.ap-group+.ap-group{border-top:1px solid var(--line);padding-top:20px}
.ap-group legend{font-family:var(--hd);font-weight:700;font-size:19px;margin-bottom:12px;padding:0}
.ap-drop{display:flex;align-items:center;gap:12px;border:2px dashed #AEB8C4;border-radius:var(--rl);padding:16px;background:var(--mist);cursor:pointer;font-weight:600}
.ap-drop:hover,.ap-drop:focus-within{border-color:var(--p);color:var(--p)}
.ap-drop input{border:0;background:transparent;padding:0;min-height:0;flex:1;font-weight:400;color:var(--ink)}
.ap-tips{color:var(--ink2);font-size:15px;margin:0 0 22px 18px;padding:0;display:grid;gap:4px}
.ap-go{width:100%;justify-content:center;min-height:54px;font-size:17px}
@media(min-width:640px){.ap-go{width:auto;min-width:260px}}
.ap-alt{margin-top:16px;font-size:15px}
.ap-ok{background:#E6F6F1;color:#0B5E47;border:1px solid #B9E5D6;padding:14px;border-radius:var(--r);margin-bottom:18px}
.ap-note{background:#FFF8E6;color:#6B4E00;border:1px solid #F5D98B;padding:14px;border-radius:var(--r);margin-bottom:18px}
.ap-cert{background:var(--mist);border-radius:var(--rl);padding:16px;margin-bottom:18px}.ap-cert .check{margin-bottom:12px}
.ap-cert:has(input[name=certified_same]:checked) .ap-cert-file{display:none}
.ap-hint{font-size:14px;color:var(--ink2);margin-top:-6px}
.ap-secure{display:flex;align-items:center;gap:8px;margin-top:22px;font-size:14px;color:var(--ink2)}
.ty-head{display:flex;align-items:center;gap:16px;margin-bottom:6px}
.ty-tick{display:inline-grid;place-items:center;width:56px;height:56px;border-radius:50%;background:#E6F6F1;color:#0B7A5C;flex:none}
.ty-ref{display:inline-block;background:var(--mist);border:1px solid var(--line);border-radius:999px;padding:6px 14px;font-weight:600;font-size:15px;margin:0 0 24px}
.ty-next{font-size:19px;margin-bottom:14px}
.ty-line{list-style:none;margin:0 0 18px;padding:0;display:grid;gap:0}
.ty-line li{position:relative;display:flex;gap:14px;padding:0 0 18px}
.ty-line li:not(:last-child)::before{content:"";position:absolute;left:15px;top:32px;bottom:0;width:2px;background:var(--line)}
.ty-line span{display:inline-grid;place-items:center;width:32px;height:32px;border-radius:50%;background:var(--p);color:#fff;font-weight:700;font-size:15px;flex:none}
.ty-line p{margin-top:4px}
.ty-actions{display:flex;flex-wrap:wrap;gap:12px}
@endunless
</style>
