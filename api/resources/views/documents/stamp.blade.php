{{--
  Printed over every page of a made document (App\Documents\DocumentFiller::stamp), one stamp page per page:
  OB-3 (20 Dec 2026): the academy's letterhead at the top of a starter's pages, and a footer with what the
  document is, "Page n of N" and the locked "Developed and Maintained by Mayura Consultancy Services" line.
  $pages, $stamp, $watermark (DRAFT / SAMPLE or null), $lh (Letterhead::for() or null), $footer.
--}}
<html><head><meta charset="utf-8"><style>
  @page { margin: 0; }
  body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #1b1d29; }
  .p { position: relative; width: 210mm; height: 296.5mm; page-break-after: always; overflow: hidden; }
  .p.last { page-break-after: auto; }
  .w { position: absolute; top: 125mm; left: 0; right: 0; text-align: center; font-size: 90px; color: rgba(200, 30, 30, .13); transform: rotate(-30deg); }
  .h { position: absolute; top: 9mm; left: 18mm; right: 18mm; height: 26mm; border-bottom: 1.2pt solid {{ $lh['colour'] ?? '#1b1d29' }}; }
  .h table { width: 100%; border-collapse: collapse; }
  .h td { vertical-align: middle; padding: 0; }
  .logo { width: 34mm; }
  .logo img { max-height: 20mm; max-width: 32mm; }
  .name { font-size: 12.5pt; font-weight: bold; }
  .trading { font-weight: normal; font-size: 9pt; color: #4a4e60; }
  .meta { font-size: 7.4pt; color: #4a4e60; line-height: 1.4; margin-top: 2pt; }
  .band { position: absolute; top: 0; left: 0; right: 0; height: 3mm; background: {{ $lh['colour'] ?? '#1b1d29' }}; }
  .f { position: absolute; left: 18mm; right: 18mm; bottom: 7mm; border-top: .5pt solid #b9bdcc; padding-top: 2pt; font-size: 6.8pt; color: #555a6e; }
  .f table { width: 100%; border-collapse: collapse; }
  .f td { padding: 0; vertical-align: top; }
  .n { text-align: right; white-space: nowrap; font-weight: bold; color: #1b1d29; width: 22mm; }
</style></head><body>
@for ($i = 1; $i <= $pages; $i++)
  <div class="p{{ $i === $pages ? ' last' : '' }}">
    @if ($watermark)<div class="w">{{ $watermark }}</div>@endif
    @if ($lh)
      <div class="band"></div>
      <div class="h"><table><tr>
        @if (! empty($lh['logo']))<td class="logo"><img src="{{ $lh['logo'] }}" alt=""></td>@endif
        <td>
          <div class="name">{{ $lh['name'] }}@if (! empty($lh['trading'])) <span class="trading">t/a {{ $lh['trading'] }}</span>@endif</div>
          <div class="meta">
            {{ collect([$lh['registration'] ? 'Reg. '.$lh['registration'] : null, $lh['accreditation'] ? 'Accreditation '.$lh['accreditation'] : null, $lh['sdp'] ? 'SDP '.$lh['sdp'] : null, $lh['seta'], $lh['vat'] ? 'VAT '.$lh['vat'] : null])->filter()->implode('  |  ') }}<br>
            @if (! empty($lh['centre']))
              {{ collect([$lh['centre']['name'].($lh['centre']['address'] ? ': '.$lh['centre']['address'] : ''), $lh['centre']['phone'], $lh['centre']['email']])->filter()->implode('  |  ') }}
            @else
              {{ collect([$lh['address'], $lh['phone'], $lh['email']])->filter()->implode('  |  ') }}
            @endif
          </div>
        </td>
      </tr></table></div>
    @endif
    <div class="f"><table><tr>
      <td>{{ $stamp }}@if (! empty($lh['footer_note']))<br>{{ $lh['footer_note'] }}@endif<br>{{ $footer }}</td>
      <td class="n">Page {{ $i }} of {{ $pages }}</td>
    </tr></table></div>
  </div>
@endfor
</body></html>
