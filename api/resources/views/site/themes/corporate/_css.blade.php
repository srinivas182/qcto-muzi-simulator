{{-- WT-1b: Corporate. Crisp Montserrat (SIL OFL), white header, square corners and a lighter photo: written for employers and
     SETA partners first, so the employer section comes straight after the two doors. --}}
<style>
@font-face{font-family:Montserrat;src:url(/site-fonts/montserrat-400.woff2) format("woff2");font-weight:400;font-display:swap}
@font-face{font-family:Montserrat;src:url(/site-fonts/montserrat-700.woff2) format("woff2");font-weight:700;font-display:swap}
@font-face{font-family:Montserrat;src:url(/site-fonts/montserrat-800.woff2) format("woff2");font-weight:800;font-display:swap}
.t-corporate{--hd:Montserrat,system-ui,sans-serif;--bd:Montserrat,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--ink:#0E1A24;--ink2:#526170;--line:#DDE3E8;--sand:color-mix(in srgb,var(--p) 6%,#F7FAFA);--deep:color-mix(in srgb,var(--p) 70%,#06141B)}
.t-corporate{font-size:16px}
.t-corporate h1,.t-corporate h2,.t-corporate h3{font-weight:800;letter-spacing:-.025em}
.t-corporate .btn{border-radius:6px}
.t-corporate .top,.is-home.t-corporate .top{position:sticky;background:#fff;border-bottom:1px solid var(--line)}
.t-corporate .brand,.t-corporate .nav a{color:var(--ink)}.t-corporate .nav .btn{background:var(--p);color:#fff}
.t-corporate .j-hero{padding-top:0;min-height:min(720px,90svh)}
.t-corporate .j-hero h1{font-size:clamp(38px,5vw,68px);line-height:1.05;max-width:14ch}
.t-corporate .j-pick{border-radius:8px}.t-corporate .j-pick label{border-radius:6px}
.t-corporate .j-door{min-height:440px}.t-corporate .j-door::after{background:linear-gradient(0deg,color-mix(in srgb,var(--deep) 92%,transparent) 20%,transparent 75%)}
.t-corporate .j-pr img,.t-corporate .j-photo img{border-radius:6px}
.t-corporate .j-emp .cover{min-height:360px}
.t-corporate .j-steps li{border-top-width:4px}
.t-corporate .j-faq details{padding:18px 0}
/* employers and partners first */
.t-corporate main{display:flex;flex-direction:column}.t-corporate main>*{order:5}
.t-corporate .j-hero{order:0}.t-corporate .j-doors{order:1}.t-corporate .j-emp{order:2}.t-corporate .j-out{order:3}.t-corporate .j-progs{order:4}
</style>
