{{-- WT-1b: Vivid. Bold colour blocks, rounded shapes and Poppins (SIL OFL): young, energetic and confident. The hero is the
     academy's own colour with the photo in a tilted frame. --}}
<style>
@font-face{font-family:Poppins;src:url(/site-fonts/poppins-400.woff2) format("woff2");font-weight:400;font-display:swap}
@font-face{font-family:Poppins;src:url(/site-fonts/poppins-600.woff2) format("woff2");font-weight:600;font-display:swap}
@font-face{font-family:Poppins;src:url(/site-fonts/poppins-700.woff2) format("woff2");font-weight:700;font-display:swap}
.t-vivid{--hd:Poppins,system-ui,sans-serif;--bd:Poppins,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--ink:#16161D;--ink2:#5B5B6B;--sand:color-mix(in srgb,var(--a) 10%,#fff);--deep:color-mix(in srgb,var(--p) 80%,#0B0B14)}
.t-vivid body,.t-vivid{font-size:16.5px}
.t-vivid h1,.t-vivid h2,.t-vivid h3{font-weight:700;letter-spacing:-.03em}
.t-vivid .top{background:var(--p)}
.t-vivid .j-hero{background:var(--p);min-height:0}
.t-vivid .j-hero::after{display:none}
.t-vivid .j-hero h1{font-size:clamp(40px,5.4vw,78px);line-height:1.02;max-width:12ch}
.t-vivid .j-kick{display:inline-block;background:var(--a);color:var(--on-a);border-radius:999px;padding:6px 14px;font-size:14px}
.t-vivid .j-pick{border-radius:28px}
.t-vivid .j-trust{border:0;background:rgba(0,0,0,.12)}
.t-vivid .j-doors{gap:16px;padding:16px}.t-vivid .j-door{border-radius:28px}
.t-vivid .j-progs{background:var(--sand)}.t-vivid .j-plist{border:0;display:grid;gap:14px}
.t-vivid .j-pr{background:#fff;border:0;border-radius:24px;padding:18px;box-shadow:0 10px 30px -18px rgba(0,0,0,.25)}
.t-vivid .j-pr img{border-radius:16px}
.t-vivid .j-photo img{border-radius:32px}
.t-vivid .j-feats li{border:0;background:var(--sand);border-radius:18px;padding:16px;margin-top:10px}
.t-vivid .j-emp{margin:0 16px;border-radius:32px;overflow:hidden}
.t-vivid .j-fg{border:0;gap:14px}.t-vivid .j-f{background:var(--sand);border-radius:24px;padding:26px!important;border:0!important}
.t-vivid .j-grad{margin:16px;border-radius:32px}
.t-vivid .j-steps li{border:0;background:var(--sand);border-radius:22px;padding:22px}.t-vivid .j-steps b{display:inline-grid;place-items:center;width:46px;height:46px;border-radius:50%;background:var(--a);color:var(--on-a);font-size:22px}
.t-vivid .j-faq details{border:0;background:var(--sand);border-radius:18px;padding:18px 20px;margin-bottom:10px}
@media(min-width:1000px){
.t-vivid .j-hero{display:block}
.t-vivid .j-hero>img{left:auto;right:max(24px,calc((100vw - 1280px)/2 + 24px));top:120px;bottom:auto;width:36%;height:520px;border-radius:36px;transform:rotate(2.5deg);box-shadow:0 30px 60px -20px rgba(0,0,0,.45)}
.t-vivid .j-hc{padding:72px 0 80px}.t-vivid .j-hc .w{grid-template-columns:minmax(0,55%)}
.t-vivid .j-fg{grid-template-columns:repeat(3,1fr)}
.t-vivid .j-steps{gap:14px}
}
@media(max-width:999px){.t-vivid .j-hero>img{position:relative;height:280px;width:auto;margin:84px 16px 0;border-radius:28px;order:-1}.t-vivid .j-hero{padding-top:0}.t-vivid .j-doors{padding:12px;gap:12px}.t-vivid .j-emp,.t-vivid .j-grad{margin:12px}}
</style>
