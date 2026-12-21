{{-- WT-1b: Editorial. White pages, a serif voice (Gelasio headings, Source Sans 3 text, SIL OFL), the photo beside the words
     instead of behind them, hairline rules. Calm and established. --}}
<style>
@font-face{font-family:Gelasio;src:url(/site-fonts/gelasio-600.woff2) format("woff2");font-weight:600;font-display:swap}
@font-face{font-family:"Source Sans 3";src:url(/site-fonts/source-sans-3-400.woff2) format("woff2");font-weight:400;font-display:swap}
@font-face{font-family:"Source Sans 3";src:url(/site-fonts/source-sans-3-700.woff2) format("woff2");font-weight:700;font-display:swap}
.t-editorial{--hd:Gelasio,Georgia,"Times New Roman",serif;--bd:"Source Sans 3",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--ink:#1B1F1D;--ink2:#56605B;--line:#E2E5E2;--sand:#F5F6F4;--deep:color-mix(in srgb,var(--p) 55%,#0C1210)}
.t-editorial h1,.t-editorial h2,.t-editorial h3{font-weight:600;letter-spacing:-.01em}
.t-editorial .btn{border-radius:4px}
.t-editorial .top,.is-home.t-editorial .top{position:sticky;background:#fff;border-bottom:1px solid var(--line)}
.t-editorial .brand,.t-editorial .nav a{color:var(--ink)}.t-editorial .nav .btn{background:var(--p);color:#fff}
.t-editorial .j-hero{color:var(--ink);background:#fff;min-height:0;padding-top:0}
.t-editorial .j-hero::after{display:none}
.t-editorial .j-hero .lead{color:var(--ink2)}.t-editorial .j-kick{color:var(--p)}
.t-editorial .j-hero h1{font-size:clamp(40px,5vw,72px);line-height:1.04;letter-spacing:-.02em;max-width:13ch}
.t-editorial .j-hero .btn-o{color:var(--ink)}
.t-editorial .j-trust{border-top:1px solid var(--line)}.t-editorial .j-trust .w{color:var(--ink2)}.t-editorial .j-trust b{color:var(--ink)}
.t-editorial .j-pick{box-shadow:none;border:1px solid var(--line);border-radius:6px}
.t-editorial .j-pick label{border-radius:4px}
.t-editorial .j-progs{background:#fff}.t-editorial .j-plist{border-top:1px solid var(--ink)}
.t-editorial .j-pr img{border-radius:2px;filter:saturate(.9)}
.t-editorial .j-door .t{max-width:520px}
.t-editorial .j-h2{letter-spacing:-.015em}
.t-editorial .j-steps b{font-family:var(--hd)}
@media(min-width:1000px){
.t-editorial .j-hero{display:block}
.t-editorial .j-hero>img{left:auto;right:max(24px,calc((100vw - 1280px)/2 + 24px));top:48px;bottom:auto;width:42%;height:calc(100% - 140px);border-radius:2px}
.t-editorial .j-hc{padding:72px 0 64px}.t-editorial .j-hc .w{grid-template-columns:minmax(0,52%);}
.t-editorial .j-pick{max-width:480px}
}
@media(max-width:999px){.t-editorial .j-hero>img{position:relative;height:300px;order:-1}}
</style>
