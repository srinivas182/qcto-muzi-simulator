{{-- LP-1c: a two-page summary for the QCTO, SETAs, SAQA and verifiers; also saved as a PDF (platform-files). --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Summary for quality bodies | {{ $name }}</title>
<meta name="description" content="How {{ $name }} keeps evidence traceable, keeps each academy's data apart and protects learners' personal information.">
<style>
@include('platform._css')
body{background:#fff}.sum{max-width:860px;margin:0 auto;padding:40px 28px 30px}
.top{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;border-bottom:3px solid var(--brand);padding-bottom:16px}
.top .logo{color:var(--ink)}.top span{font-size:14px;color:var(--ink2)}
.sum h1{font-size:clamp(28px,4vw,38px);margin-top:26px}.sum .lead{font-size:17px;margin-top:10px;max-width:none}
.sum h2{font-size:20px;margin-top:26px;color:var(--brand)}.sum p,.sum li{font-size:15px;line-height:1.55;color:#2B2F4C}.sum p{margin-top:8px}
.sum ul{margin-top:8px;padding-left:20px;display:grid;gap:4px}.two{display:grid;grid-template-columns:1fr 1fr;gap:0 34px}
.box{margin-top:22px;background:var(--mist);border-radius:14px;padding:16px 18px}.box ol{margin-top:8px;padding-left:20px;display:grid;gap:3px}.box li{font-size:14.5px}
.foot{margin-top:30px;padding-top:14px;border-top:1px solid var(--line);display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;font-size:13px;color:var(--ink2)}.foot a{font-weight:600;color:var(--ink)}
.actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:18px}.pb{break-before:page}
@@media screen and (max-width:700px){.two{grid-template-columns:1fr}}.box{break-inside:avoid}.top .logo b{flex:none}
@@media print{.actions{display:none}.sum{padding:0}@@page{size:A4;margin:16mm 16mm 14mm}}
</style>
</head>
<body>
<main class="sum">
  <div class="top"><a class="logo" href="/"><b>{{ $initials }}</b>{{ $name }}</a><span>Summary for quality bodies · QCTO, SETAs, SAQA and verifiers</span></div>
  <h1>Traceable evidence for occupational programmes.</h1>
  <p class="lead">{{ $name }} is the platform training providers use to run QCTO occupational programmes: applications, classes, attendance, assessment and moderation, workplace logbooks, SETA projects and readiness for the external assessment. Learners get lessons, workplace simulators and quizzes on their phones. This summary sets out how the records a quality body relies on are made and kept.</p>
  <div class="actions"><a class="btn b-brand" href="/platform-files/quality-bodies-summary.pdf">Download the PDF</a><a class="btn b-line" href="/quality-bodies">Back to For Quality Bodies</a></div>

  <div class="two">
    <div>
      <h2>Who did what, and when</h2>
      <ul>
        <li>Every assessor and moderator sign-off records the person and the date, so the order of assessment and moderation can be seen.</li>
        <li>Signatures also record where they were made.</li>
        <li>Mentors sign workplace logbooks on their phone, for the learners linked to them.</li>
        <li>Simulator runs and quiz results are kept on the learner’s record.</li>
      </ul>
      <h2>Attendance</h2>
      <ul>
        <li>Learners check in on their own device, which is tied to them; the time and lateness are recorded.</li>
        <li>A mark made by a facilitator is recorded as such, with the reason.</li>
        <li>The register shows how each mark was made.</li>
      </ul>
    </div>
    <div>
      <h2>Identity</h2>
      <ul>
        <li>Applicants photograph their South African ID; the number is read on the server and stored encrypted. Only the last four digits are shown.</li>
        <li>Names are matched to the ID before a learner is accepted; passports and certified copies are handled, with their dates.</li>
      </ul>
      <h2>Evidence in one structure</h2>
      <ul>
        <li>Every provider on the platform keeps evidence in the same structure: on the learner’s record, by module.</li>
        <li>A verifier sees the same layout at every provider.</li>
      </ul>
    </div>
  </div>

  <div class="pb"></div>
  <div class="box" style="margin-top:0"><b>Following one learner</b>
    <ol><li>Application, with the ID read and checked</li><li>Learner and employer agreements, signed and dated</li><li>Knowledge modules, with attendance</li><li>Practical skills and simulator results</li><li>Workplace logbook, signed by the mentor</li><li>Assessor sign-off, then moderation</li><li>Readiness for the external assessment (EISA)</li></ol>
  </div>

  <h2>Each academy’s data kept apart</h2>
  <p>Every academy on the platform has its own records. The separation is enforced by the database itself (row-level security), not only by the application, and it is tested automatically on every change to the software.</p>
  <h2>Protection of personal information (POPIA)</h2>
  <ul>
    <li>Each learner’s consent is recorded, with the time it was given.</li>
    <li>Access is by role: a person sees only what their role needs.</li>
    <li>Sensitive actions (such as opening an ID copy or exporting a report) are written to an audit log.</li>
    <li>Learners’ personal information is not sent to AI services; only course content is.</li>
    <li>Only the information a programme needs is collected.</li>
  </ul>
  <h2>Curriculum-led</h2>
  <p>Lessons, simulators and quizzes are built for QCTO occupational programmes and organised by the curriculum’s modules.</p>
  <h2>What this summary does not do</h2>
  <p>The platform keeps records; it does not accredit providers, assess learners or issue certificates. Those remain with the provider’s registered assessors and moderators, the SETAs and the QCTO.</p>

  <div class="foot"><span>© {{ date('Y') }} {{ $name }} · {{ $domain }}</span><a href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a></div>
</main>
</body>
</html>
