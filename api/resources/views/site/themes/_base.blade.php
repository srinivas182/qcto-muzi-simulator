{{-- WT-1: the shared structure of the photo-led designs (Jacaranda, Editorial, Vivid, Corporate, Night): layout, sections
     and phone-first rules. Each design adds its own type and look in themes/<design>/_css. No JavaScript. --}}
@php
    $hex = ltrim((string) $acc, '#');
    $lum = strlen($hex) === 6 ? (0.299 * hexdec(substr($hex, 0, 2)) + 0.587 * hexdec(substr($hex, 2, 2)) + 0.114 * hexdec(substr($hex, 4, 2))) / 255 : 0;
    $onAcc = $lum > 0.6 ? '#1A1423' : '#fff'; // text on the accent colour stays readable whatever the brand
@endphp
<style>
.themed{--ink:#1A1423;--ink2:#5E5668;--line:#E7E2EC;
--deep:color-mix(in srgb,var(--p) 42%,#12081C);--sand:color-mix(in srgb,var(--p) 6%,#fff);--on-a:{{ $onAcc }};--r:999px;overflow-x:clip}
.themed h1,.themed h2,.themed h3{font-weight:400;letter-spacing:-.02em}
.themed .w{max-width:1280px}
.themed .btn{border-radius:999px;min-height:52px;padding:0 26px;font-weight:700}
.themed .btn-a{color:var(--on-a)}
.themed .top{background:var(--deep);border:0}.themed .top .w{min-height:76px}
.themed .brand,.themed .nav a{color:#fff}.themed .nav a{opacity:.88}.themed .nav .btn{opacity:1;background:#fff;color:var(--ink);min-height:44px}
.themed .mono{background:var(--a);color:var(--on-a);border-radius:12px}
.themed .foot{background:var(--ink)}
.themed .sec-mist{background:var(--sand)}
/* home: the header floats over the hero photo */
.is-home .top{position:absolute;left:0;right:0;background:transparent}
.j-h2{font-size:clamp(32px,4.2vw,58px);line-height:1.04;max-width:17ch}
.j-lead{color:var(--ink2);font-size:19px;max-width:560px;margin-top:16px}
.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.themed .cta{display:flex;flex-wrap:wrap;gap:12px;margin-top:32px}
.cover{position:relative;overflow:hidden}.cover>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.j-hero{min-height:min(860px,100svh);color:#fff;display:flex;flex-direction:column;padding-top:76px}
.j-hero::after,.j-door::after,.j-grad::after{content:"";position:absolute;inset:0}
.j-hero::after{background:linear-gradient(90deg,color-mix(in srgb,var(--deep) 94%,transparent) 0%,color-mix(in srgb,var(--deep) 78%,transparent) 40%,transparent 72%),linear-gradient(0deg,color-mix(in srgb,var(--deep) 70%,transparent),transparent 40%)}
.j-hc{position:relative;z-index:2;flex:1;display:grid;align-items:center;padding:48px 0}
.j-hc .w{width:100%;display:grid;gap:40px;align-items:center}
@media(min-width:1000px){.j-hc .w{grid-template-columns:minmax(0,1fr) 380px}}
.j-kick{font-weight:700;font-size:15px;color:var(--a)}
.j-hero h1{font-size:clamp(44px,6.6vw,96px);line-height:.98;letter-spacing:-.04em;max-width:11.5ch;margin:14px 0 22px}
.j-hero .lead{color:rgba(255,255,255,.88);font-size:20px;max-width:34ch}
.j-pick{background:rgba(255,255,255,.97);color:var(--ink);border-radius:22px;padding:24px;box-shadow:0 30px 80px rgba(0,0,0,.35);font-size:15px}
.j-pick h2{font-size:21px;letter-spacing:-.01em}.j-pick p{color:var(--ink2);margin-top:4px}
.j-pick fieldset{border:0;padding:0;margin:14px 0 0;display:flex;flex-wrap:wrap;gap:8px}
.j-pick label{display:inline-flex;align-items:center;min-height:44px;border:1.5px solid var(--line);border-radius:999px;padding:0 14px;cursor:pointer}
.j-pick input{position:absolute;opacity:0;width:1px;height:1px}
.j-pick label:has(input:checked){background:var(--p);border-color:var(--p);color:#fff}
.j-pick label:has(input:focus-visible){outline:3px solid var(--a);outline-offset:2px}
.j-pick .btn{width:100%;justify-content:center;margin-top:18px}
.j-trust{position:relative;z-index:2;border-top:1px solid rgba(255,255,255,.2)}
.j-trust .w{display:flex;gap:18px 46px;padding-top:20px;padding-bottom:24px;flex-wrap:wrap;font-size:15px;color:rgba(255,255,255,.78)}
.j-trust b{color:#fff;display:block}
.j-doors{display:grid}.j-door{min-height:520px;color:#fff;display:flex;align-items:flex-end}
.j-door::after{background:linear-gradient(0deg,color-mix(in srgb,var(--deep) 94%,transparent) 30%,color-mix(in srgb,var(--deep) 30%,transparent) 70%,transparent)}
.j-door .t{position:relative;z-index:1;padding:48px;max-width:580px}.j-door small{font-weight:700;color:var(--a);font-size:15px}
.j-door h2{font-size:clamp(28px,3vw,44px);line-height:1.06;margin:10px 0 12px}.j-door p{color:rgba(255,255,255,.86)}
.j-door a{margin-top:20px;display:inline-block;font-weight:700;color:#fff;text-decoration:none;border-bottom:2px solid var(--a);padding-bottom:3px}
.j-sec{padding:112px 0}
.j-out .og{display:grid;gap:56px;margin-top:20px}
.j-big{display:grid;grid-template-columns:1fr 1fr;gap:36px 28px;margin-top:36px}
.j-big b{font:400 clamp(42px,5vw,64px)/1 var(--hd);letter-spacing:-.04em;display:block}.j-big span{color:var(--ink2);font-size:15px}
.j-chart h3{font:700 20px var(--bd)}.j-chart small{color:var(--ink2);font-size:14px}
.j-bars{margin:22px 0 0;padding:0;list-style:none;display:grid;gap:14px}
.j-bar{display:grid;grid-template-columns:minmax(0,170px) minmax(0,1fr) 44px;gap:14px;align-items:center;font-size:15px}
.j-bar i{height:28px;border-radius:0 6px 6px 0;background:color-mix(in srgb,var(--p) 35%,#fff);min-width:4px}.j-bar:first-child i{background:var(--p)}.j-bar b{text-align:right}
.j-progs{background:var(--sand)}
.j-plist{margin-top:44px;border-top:2px solid var(--ink)}
.j-pr{display:grid;grid-template-columns:96px minmax(0,1fr);gap:14px 18px;align-items:center;padding:20px 0;border-bottom:1px solid color-mix(in srgb,var(--p) 18%,#fff);color:inherit;text-decoration:none}
.j-pr img{width:96px;height:72px;object-fit:cover;border-radius:10px}
.j-pr h3{font-size:clamp(21px,2vw,25px);line-height:1.12}.j-pr small{font-weight:700;font-size:13px;color:var(--p)}
.j-pr .j-jobs,.j-pr .j-meta{grid-column:2;font-size:15px;color:var(--ink2)}.j-pr .j-jobs b{display:block;color:var(--ink);font-size:14px}
.j-pr .j-meta b{color:var(--ink)}.j-pr h3 a{color:inherit;text-decoration:none}.j-pr h3 a:hover{text-decoration:underline;text-underline-offset:4px}.j-pr .j-meta a{font-weight:700;color:var(--p);display:inline-block;padding:10px 0}
.j-why .wg{display:grid;gap:56px;align-items:center}
.j-photo{position:relative}.j-photo img{border-radius:8px;aspect-ratio:4/5;object-fit:cover;width:100%}
.j-feats{margin:30px 0 0;padding:0;list-style:none}.j-feats li{display:grid;grid-template-columns:40px minmax(0,1fr);gap:14px;padding:18px 0;border-top:1px solid var(--line)}
.j-feats svg{color:var(--p);margin-top:3px}.j-feats b{display:block;font-size:18px}.j-feats span{color:var(--ink2)}
.j-emp{background:var(--deep);color:#fff;display:grid}.j-emp .er{padding:88px 24px}.j-emp .j-lead{color:rgba(255,255,255,.78)}
.j-emp .cover{min-height:380px}
.j-ticks{list-style:none;padding:0;margin:28px 0 0}.j-ticks li{padding:15px 0;border-top:1px solid rgba(255,255,255,.16);display:grid;grid-template-columns:30px minmax(0,1fr)}
.j-ticks svg{color:var(--a);margin-top:4px}
.j-fg{display:grid;margin-top:44px;border-top:2px solid var(--ink)}
.j-f{padding:26px 0;border-bottom:1px solid var(--line)}.j-f small{font-weight:700;color:var(--p);font-size:14px}.j-f h3{font-size:24px;margin:8px 0 10px}.j-f p{color:var(--ink2)}
.j-grad{min-height:560px;color:#fff;display:flex;align-items:flex-end}
.j-grad::after{background:linear-gradient(0deg,color-mix(in srgb,var(--deep) 88%,transparent),color-mix(in srgb,var(--deep) 10%,transparent) 65%)}
.j-grad .w{position:relative;z-index:1;padding-bottom:64px;width:100%;display:flex;justify-content:space-between;align-items:end;gap:28px;flex-wrap:wrap}.j-grad h2{max-width:15ch}
.j-grad .btn{background:#fff;color:var(--ink)}
.j-steps{display:grid;gap:22px;margin:44px 0 0;padding:0;list-style:none}
.j-steps li{border-top:2px solid var(--line);padding-top:20px}.j-steps li:first-child{border-color:var(--p)}
.j-steps b{font:400 36px/1 var(--hd);color:color-mix(in srgb,var(--p) 25%,#fff)}.j-steps li:first-child b{color:var(--p)}
.j-steps h3{font-size:19px;margin:10px 0 6px}.j-steps p{font-size:15px;color:var(--ink2)}
.j-faq{display:grid;gap:40px}.j-faq details{border-top:1px solid var(--line);padding:20px 0}
.j-faq summary{font-weight:700;font-size:19px;cursor:pointer;list-style:none;display:flex;justify-content:space-between;gap:16px;min-height:28px}
.j-faq summary::-webkit-details-marker{display:none}.j-faq summary::after{content:"+";color:var(--p);font-size:24px;line-height:1}
.j-faq details[open] summary::after{content:"\2212"}.j-faq details p{color:var(--ink2);margin-top:10px}
.j-help{display:flex;flex-wrap:wrap;gap:10px;margin-top:22px}
@media(min-width:880px){
.j-doors{grid-template-columns:1fr 1fr}.j-door{min-height:580px}
.j-out .og{grid-template-columns:.85fr 1.15fr;gap:80px}
.j-pr{grid-template-columns:150px minmax(0,1.1fr) minmax(0,1fr) 190px;gap:30px}.j-pr img{width:150px;height:104px}
.j-pr .j-jobs,.j-pr .j-meta{grid-column:auto}.j-pr .j-meta{text-align:right}
.j-why .wg{grid-template-columns:1.05fr .95fr;gap:80px}
.j-emp{grid-template-columns:1fr 1fr}.j-emp .er{padding:100px 64px}.j-emp .cover{min-height:680px}
.j-fg{grid-template-columns:repeat(3,1fr)}.j-f{padding:30px 34px 0 0;border:0}.j-f+.j-f{padding-left:34px;border-left:1px solid var(--line)}
.j-steps{grid-template-columns:repeat(5,1fr);gap:0}.j-steps li{padding-right:24px}
.j-faq{grid-template-columns:.8fr 1.2fr;gap:60px}
}
@media(max-width:879px){
.w{padding:0 20px}.j-sec{padding:72px 0}
.j-hero::after{background:linear-gradient(0deg,color-mix(in srgb,var(--deep) 94%,transparent) 35%,color-mix(in srgb,var(--deep) 45%,transparent))}
.j-door{min-height:460px}.j-door .t{padding:28px 20px}.j-grad{min-height:440px}
.j-bar{grid-template-columns:minmax(0,120px) minmax(0,1fr) 40px;font-size:14px}
}
@media(prefers-reduced-motion:no-preference){.j-pr img,.j-door img{transition:transform .5s ease}.j-pr:hover img{transform:scale(1.04)}}
.themed main{display:flex;flex-direction:column}.j-qs{padding-top:0}
/* WT-3: inner pages (programme, employers, about) open on the design's deep colour */
.themed .hero:not(.j-hero){background:var(--deep);color:#fff}.themed .hero:not(.j-hero) .lead{color:rgba(255,255,255,.86)}.themed .hero:not(.j-hero) .btn-o{color:#fff}
.themed .hero:not(.j-hero) .stage{background:color-mix(in srgb,var(--p) 30%,var(--deep))}.themed .hero:not(.j-hero) .back{color:#fff}
.t-editorial .hero:not(.j-hero){background:var(--sand);color:var(--ink)}.t-editorial .hero:not(.j-hero) .lead{color:var(--ink2)}.t-editorial .hero:not(.j-hero) .btn-o{color:var(--ink)}.t-editorial .hero:not(.j-hero) .stage{background:#fff}
</style>
