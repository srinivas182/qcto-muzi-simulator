@@font-face{font-family:Bricolage;src:url(/site-fonts/bricolage-grotesque-700.woff2) format("woff2");font-display:swap;font-weight:700}
@@font-face{font-family:Bricolage;src:url(/site-fonts/bricolage-grotesque-500.woff2) format("woff2");font-display:swap;font-weight:500}
@@font-face{font-family:Instrument;src:url(/site-fonts/instrument-sans-400.woff2) format("woff2");font-display:swap;font-weight:400}
@@font-face{font-family:Instrument;src:url(/site-fonts/instrument-sans-600.woff2) format("woff2");font-display:swap;font-weight:600}
:root{--ink:#0F1330;--ink2:#565B78;--line:#E4E5EF;--mist:#F5F5FA;--brand:#4B45D6;--brand2:#8E89FF;--night:#0B0A24;--night2:#16143A;--gold:#F2B33D;--ok:#17996A;--warn:#D9822B;--bad:#D14343}
*{box-sizing:border-box;margin:0}html{-webkit-text-size-adjust:100%}body{font:17px/1.6 Instrument,system-ui,sans-serif;color:var(--ink);background:#fff;overflow-x:clip}
a{color:inherit;text-decoration:none}img{display:block;max-width:100%}
h1,h2,h3,h4{font-family:Bricolage,system-ui,sans-serif;font-weight:700;letter-spacing:-.02em;line-height:1.08}
.w{max-width:1240px;margin:0 auto;padding:0 32px}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:50px;padding:0 24px;border-radius:12px;font-weight:600;font-size:16px;white-space:nowrap}
.b-gold{background:var(--gold);color:var(--ink)}.b-line{border:1.5px solid currentColor}.b-ink{background:var(--ink);color:#fff}.b-brand{background:var(--brand);color:#fff}
.lead{font-size:20px;color:var(--ink2);max-width:640px}
.sec{padding:110px 0}.h2{font-size:clamp(30px,4vw,54px);max-width:20ch}
.kick{display:inline-block;font-weight:600;font-size:15px;color:var(--brand);margin-bottom:14px}
.dark{background:var(--night);color:#fff}.dark .lead{color:#C9C8E6}.dark .kick{color:var(--gold)}
.mist{background:var(--mist)}
.sample{font-size:12.5px;color:var(--ink2)}
.cta{display:flex;gap:12px;flex-wrap:wrap;margin-top:32px}
/* nav */
.nav{background:var(--night);color:#fff;position:relative;z-index:5}.nav .w{display:flex;align-items:center;gap:30px;height:74px}
.logo{display:flex;align-items:center;gap:10px;font:700 19px Bricolage,sans-serif;white-space:nowrap}.logo b{width:36px;height:36px;border-radius:10px;background:var(--brand);display:grid;place-items:center;font-size:14px;color:#fff}
.nav .l{display:flex;gap:26px;font-size:15px;color:#C9C8E6;margin-left:14px}.nav .l a[aria-current]{color:#fff;box-shadow:inset 0 -2px var(--gold)}
.nav .r{margin-left:auto;display:flex;gap:14px;align-items:center;font-size:15px;font-weight:600}.nav .btn{min-height:42px;padding:0 18px;font-size:15px}
/* page hero */
.phero{background:var(--night);color:#fff;padding:90px 0 100px;position:relative;overflow:hidden}
.phero::before{content:"";position:absolute;inset:0;background:radial-gradient(800px 400px at 85% 0%,rgba(75,69,214,.5),transparent 70%)}
.phero .w{position:relative;display:grid;grid-template-columns:1.05fr .95fr;gap:60px;align-items:center}
.phero h1{font-size:clamp(40px,5.2vw,72px);max-width:15ch}.phero .lead{color:#C9C8E6;margin-top:22px}
.phero .pic{border-radius:22px;overflow:hidden;aspect-ratio:5/4;box-shadow:0 40px 80px -30px rgba(0,0,0,.6)}.phero .pic img{width:100%;height:100%;object-fit:cover}
/* journey */
.journey{margin-top:60px;display:grid;grid-template-columns:repeat(var(--n,6),1fr);position:relative}
.journey::before{content:"";position:absolute;left:0;right:0;top:23px;height:2px;background:linear-gradient(90deg,var(--brand2),var(--gold))}
.journey li{list-style:none;position:relative;padding-right:16px}
.journey .d{width:48px;height:48px;border-radius:50%;display:grid;place-items:center;font:700 16px Bricolage,sans-serif;position:relative;z-index:1;background:#fff;border:2px solid var(--brand);color:var(--brand)}
.dark .journey .d{background:var(--night);color:#fff;border-color:var(--brand2)}
.journey h3{font-size:18px;margin-top:18px}.journey p{font-size:14.5px;color:var(--ink2);margin-top:6px;line-height:1.5}.dark .journey p{color:#B9B8DA}
.journey ol,.journey{padding:0}
/* struggles */
.sg{margin-top:56px;display:grid;grid-template-columns:repeat(3,1fr);gap:18px}
.s{border:1px solid var(--line);border-radius:18px;padding:26px;background:#fff;display:flex;flex-direction:column}
.s .st{font-size:12.5px;font-weight:600;color:var(--ink2);display:flex;gap:8px;align-items:center}.s .st i{width:8px;height:8px;border-radius:50%;background:var(--bad)}
.s .q{font:500 20px/1.3 Bricolage,sans-serif;margin-top:10px;letter-spacing:-.01em}
.s .a{margin-top:auto;padding-top:18px;border-top:1px dashed var(--line);font-size:15.5px;color:var(--ink2);margin-top:18px}
.s .a b{display:flex;gap:8px;align-items:center;color:var(--ok);font-size:14px;margin-bottom:4px}
.s .a b::before{content:"";width:16px;height:16px;border-radius:50%;background:var(--ok) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='4'%3E%3Cpath d='M5 12.5 10 17 19 7'/%3E%3C/svg%3E") center/10px no-repeat}
.groups{margin-top:46px;display:flex;gap:8px;flex-wrap:wrap}.groups span{border:1px solid var(--line);border-radius:999px;padding:7px 14px;font-size:14px;color:var(--ink2)}.groups span:first-child{background:var(--ink);color:#fff;border-color:var(--ink)}
/* split feature */
.split{display:grid;grid-template-columns:1fr 1fr;gap:70px;align-items:center}
.ticks{list-style:none;padding:0;margin-top:26px;display:grid;gap:0}.ticks li{padding:14px 0;border-top:1px solid var(--line);display:grid;grid-template-columns:28px 1fr}.ticks li::before{content:"✓";color:var(--ok);font-weight:700}
.dark .ticks li{border-color:rgba(255,255,255,.14);color:#D6D5EE}.dark .ticks li::before{color:var(--gold)}
/* product window */
.win{background:#fff;color:var(--ink);border-radius:16px;overflow:hidden;box-shadow:0 30px 70px -30px rgba(15,19,48,.45);border:1px solid var(--line);font-size:13.5px;text-align:left}
.win .bar{display:flex;align-items:center;gap:7px;padding:11px 14px;border-bottom:1px solid var(--line);background:#FAFAFD}.win .bar i{width:9px;height:9px;border-radius:50%;background:#DADBE6}.win .bar span{margin-left:10px;color:var(--ink2);font-size:12.5px}
.win .body{padding:18px;background:#F7F7FB}
.tbl{width:100%;border-collapse:collapse;background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden;font-size:13px}.tbl th{text-align:left;font-weight:600;color:var(--ink2);padding:10px 12px;background:#FAFAFD;border-bottom:1px solid var(--line)}.tbl td{padding:10px 12px;border-bottom:1px solid var(--line)}
.pill{font-size:11.5px;font-weight:600;padding:3px 9px;border-radius:999px;white-space:nowrap}.p-ok{background:#E3F5EC;color:var(--ok)}.p-w{background:#FCEFDF;color:var(--warn)}.p-b{background:#FBE5E5;color:var(--bad)}.p-n{background:#ECEBFF;color:var(--brand)}
.tile{background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px 16px}.tile h4{font:600 12.5px Instrument,sans-serif;color:var(--ink2)}.tile .n{font:700 26px/1.15 Bricolage,sans-serif;margin-top:4px}.tile .s2{font-size:12.5px;color:var(--ink2)}
/* final + footer */
.final{background:var(--brand);color:#fff;border-radius:28px;padding:64px;display:grid;grid-template-columns:1.2fr .8fr;gap:40px;align-items:center;margin:110px auto 0}
.final .lead{color:#E0DFFF}
footer{padding:70px 0 30px;font-size:15px;color:var(--ink2)}.fc{display:grid;grid-template-columns:1.4fr 1fr 1fr 1fr;gap:30px}footer h4{color:var(--ink);font-size:15px;margin-bottom:12px}footer p{margin:6px 0}
.mcs{margin-top:50px;padding-top:22px;border-top:1px solid var(--line);display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap;font-size:14px}.mcs a{font-weight:600;color:var(--ink)}
@@media(max-width:980px){
.w{padding:0 20px}.sec{padding:72px 0}
.nav .l,.nav .r a:first-child{display:none}.nav .w{gap:10px}.logo{font-size:15px;gap:8px;white-space:normal;line-height:1.1;max-width:150px}.logo b{width:32px;height:32px;font-size:12px}.nav .r{gap:8px}.nav .btn{padding:0 12px;font-size:14px;min-height:40px}
.phero{padding:56px 0 64px}.phero .w,.split,.final{grid-template-columns:1fr;gap:32px}
.journey{grid-template-columns:1fr!important}.journey::before{left:23px;right:auto;top:0;bottom:0;width:2px;height:auto;background:linear-gradient(180deg,var(--brand2),var(--gold))}
.journey li{display:grid;grid-template-columns:48px 1fr;gap:0 16px;padding:0 0 22px}.journey h3{margin-top:10px}.journey p{grid-column:2;margin-top:2px}
.sg{grid-template-columns:1fr}.final{padding:40px 24px}.fc{grid-template-columns:1fr 1fr}
.tbl{font-size:12px}.tbl th,.tbl td{padding:8px}
}
@@media(min-width:981px){.sg2{grid-template-columns:repeat(2,1fr)}}
@@media(min-width:981px) and (max-width:1180px){.sg{grid-template-columns:1fr 1fr}}
