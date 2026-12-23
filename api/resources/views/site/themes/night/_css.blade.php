{{-- WT-1b: Night. A dark site from top to bottom, Bitter headings and Fira Sans text (SIL OFL), the academy's colours glowing
     on charcoal: suited to tech and coding academies. --}}
<style>
@font-face{font-family:Bitter;src:url(/site-fonts/bitter-700.woff2) format("woff2");font-weight:700;font-display:swap}
@font-face{font-family:"Fira Sans";src:url(/site-fonts/fira-sans-400.woff2) format("woff2");font-weight:400;font-display:swap}
@font-face{font-family:"Fira Sans";src:url(/site-fonts/fira-sans-600.woff2) format("woff2");font-weight:600;font-display:swap}
.t-night{--hd:Bitter,Georgia,serif;--bd:"Fira Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--paper:#121417;--ink:#EEF0F3;--ink2:#A8AFBA;--line:#2A2F36;--mist:#181B1F;--sand:#181B1F;
--deep:color-mix(in srgb,var(--p) 25%,#0C0E10);--glow:color-mix(in srgb,var(--p) 55%,#9FD3FF);background:var(--paper);color:var(--ink);color-scheme:dark}
.t-night h1,.t-night h2,.t-night h3{font-weight:700;letter-spacing:-.015em}
.t-night a{color:var(--glow)}.t-night .btn-a{color:var(--on-a)}.t-night .btn-p{color:#fff}
.t-night .top{background:#0C0E10;border-bottom:1px solid var(--line)}.is-home.t-night .top{background:transparent;border:0}
.t-night .brand,.t-night .nav a{color:#fff}
.t-night .j-kick{color:var(--glow)}
.t-night .j-pick{background:#1A1E23;color:var(--ink);border:1px solid var(--line)}
.t-night .j-pick p{color:var(--ink2)}.t-night .j-pick label{border-color:var(--line)}
.t-night .j-big b{color:var(--glow)}
.t-night .j-bar i{background:color-mix(in srgb,var(--glow) 35%,#121417)}.t-night .j-bar:first-child i{background:var(--glow)}
.t-night .j-plist{border-top-color:var(--line)}.t-night .j-pr{border-bottom-color:var(--line);color:var(--ink)}.t-night .j-pr small{color:var(--glow)}
.t-night .j-pr .j-meta a{color:var(--glow)}
.t-night .j-feats svg{color:var(--glow)}
.t-night .j-emp{background:#0C0E10;border-top:1px solid var(--line);border-bottom:1px solid var(--line)}
.t-night .j-fg{border-top-color:var(--line)}.t-night .j-f small{color:var(--glow)}
.t-night .j-grad .btn{color:#121417}
.t-night .j-steps li:first-child{border-color:var(--glow)}.t-night .j-steps li:first-child b{color:var(--glow)}.t-night .j-steps b{color:#3A414B}
.t-night .j-faq summary::after{color:var(--glow)}
.t-night .foot{background:#0C0E10;border-top:1px solid var(--line)}
.t-night .row,.t-night .rows{border-color:var(--line)}
.t-night input,.t-night select,.t-night textarea{background:#1A1E23;color:var(--ink);border-color:var(--line)}.t-night:not(.is-home) input,.t-night:not(.is-home) select,.t-night:not(.is-home) textarea{background:#fff;color:var(--ink)}
.t-night:not(.is-home){--paper:#fff;--ink:#1A2532;--ink2:#4A5868;--line:#D6DDE5;--mist:#EEF2F6;color-scheme:light}
.t-night:not(.is-home) a{color:var(--p)}.t-night:not(.is-home) .top a:not(.btn),.t-night:not(.is-home) .foot a{color:#fff}
</style>
