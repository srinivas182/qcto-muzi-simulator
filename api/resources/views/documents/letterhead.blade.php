{{--
  SF-3a: the academy letterhead for every PDF. Include inside <head> … </body> as:
    @include('documents.letterhead', ['lh' => $lh, 'doc' => $doc ?? null, 'qr' => $qr ?? null])
  $lh: App\Documents\Letterhead::for(); $doc: App\Models\IssuedDocument (number + QR in the footer).
--}}
<style>
  @page { margin: 34mm 18mm 26mm 18mm; }
  .lh-head { position: fixed; top: -27mm; left: 0; right: 0; height: 22mm; border-bottom: 1.2pt solid {{ $lh['colour'] ?? '#1b1d29' }}; }
  .lh-head table { width: 100%; border-collapse: collapse; }
  .lh-head td { vertical-align: middle; padding: 0; }
  .lh-logo { width: 34mm; }
  .lh-logo img { max-height: 18mm; max-width: 32mm; }
  .lh-name { font-size: 12.5pt; font-weight: bold; color: #1b1d29; }
  .lh-meta { font-size: 7.6pt; color: #4a4e60; line-height: 1.35; }
  .lh-foot { position: fixed; bottom: -20mm; left: 0; right: 0; height: 17mm; border-top: .6pt solid #d9dbe6; font-size: 7.4pt; color: #626679; }
  .lh-foot table { width: 100%; border-collapse: collapse; }
  .lh-foot td { vertical-align: top; padding-top: 3pt; }
  .lh-qr img { width: 15mm; height: 15mm; }
  .lh-sign { margin-top: 8pt; }
  .lh-sign img { max-height: 16mm; max-width: 55mm; }
  .lh-sign .line { border-top: .6pt solid #1b1d29; width: 85mm; padding-top: 2pt; font-size: 8.5pt; }
</style>
<div class="lh-head">
  <table><tr>
    @if ($lh['logo'])<td class="lh-logo"><img src="{{ $lh['logo'] }}" alt=""></td>@endif
    <td>
      <div class="lh-name">{{ $lh['name'] }}@if ($lh['trading']) <span style="font-weight:normal;font-size:9pt;color:#4a4e60">t/a {{ $lh['trading'] }}</span>@endif</div>
      <div class="lh-meta">
        {{ collect([$lh['registration'] ? 'Reg. '.$lh['registration'] : null, $lh['accreditation'] ? 'QCTO accreditation '.$lh['accreditation'] : null, $lh['sdp'] ? 'SDP '.$lh['sdp'] : null, $lh['seta'], $lh['vat'] ? 'VAT '.$lh['vat'] : null])->filter()->implode('  |  ') }}<br>
        @if ($lh['centre'])
          {{ collect([$lh['centre']['name'].($lh['centre']['address'] ? ': '.$lh['centre']['address'] : ''), $lh['centre']['phone'], $lh['centre']['email']])->filter()->implode('  |  ') }}
        @else
          {{ collect([$lh['address'], $lh['phone'], $lh['email']])->filter()->implode('  |  ') }}
        @endif
      </div>
    </td>
  </tr></table>
</div>
<div class="lh-foot">
  <table><tr>
    <td>
      @php($docLine = empty($doc) ? null : $doc->number.' · issued '.$doc->issued_at->copy()->tz(config('app.display_timezone'))->format('j F Y').(empty($qr) ? '' : ' · scan the code to check this document is genuine'))
      @if ($docLine)<strong>{{ $docLine }}</strong><br>@endif
      @if ($lh['footer_note']){{ $lh['footer_note'] }}<br>@endif
      Developed and Maintained by Mayura Consultancy Services · www.mayuraconsultancy.com
    </td>
    @if (! empty($qr))<td class="lh-qr" style="width:17mm;text-align:right"><img src="{{ $qr }}" alt=""></td>@endif
  </tr></table>
</div>
