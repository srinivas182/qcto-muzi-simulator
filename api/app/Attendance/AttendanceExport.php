<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Attendance exports (Sprint 8.5): a CSV of a class's registers over a period (for the provider's own records
 * and SETA claims), and one register as a PDF to print and sign. Both are audited. Spreadsheet formulas are
 * neutralised in the CSV (a name starting with "=" stays text).
 */
final class AttendanceExport
{
    private const TZ = 'Africa/Johannesburg';

    public function __construct(private readonly AuditLogger $audit) {}

    public function csv(Cohort $cohort, CarbonImmutable $from, CarbonImmutable $to, User $by): string
    {
        $sessions = AttendanceSession::query()->where('cohort_id', $cohort->id)->whereBetween('starts_at', [$from->startOfDay()->utc(), $to->endOfDay()->utc()])
            ->orderBy('starts_at')->get();
        $out = fopen('php://temp', 'r+');
        assert($out !== false);
        fputcsv($out, ['Date', 'Start', 'End', 'Topic', 'Place', 'Learner', 'Status', 'Checked in', 'Flags', 'Marked by hand', 'Reason', 'How', 'Checked out', 'Still-here checks missed'], ',', '"', '');
        foreach ($sessions as $s) {
            $marks = AttendanceMark::query()->where('session_id', $s->id)->get()->keyBy('enrolment_id');
            foreach (Attendance::roll($s)->sortBy(fn ($e) => $e->learner->surname.' '.$e->learner->first_names) as $e) {
                $m = $marks->get($e->id);
                fputcsv($out, array_map(self::safe(...), [
                    $s->starts_at->setTimezone(self::TZ)->toDateString(), $s->starts_at->setTimezone(self::TZ)->format('H:i'), $s->ends_at->setTimezone(self::TZ)->format('H:i'),
                    (string) $s->title, $s->place, trim($e->learner->first_names.' '.$e->learner->surname),
                    $m === null ? ($s->closed_at === null ? 'not yet' : 'absent') : $m->status,
                    $m?->checked_in_at?->setTimezone(self::TZ)->format('H:i') ?? '', implode(' ', $m->flags ?? []),
                    $m?->source === 'manual' ? 'yes' : '', (string) $m?->reason,
                    // 5c-4: how they checked in (registered phone, code after signing in, or by hand), and when they left.
                    ['phone' => 'registered phone', 'code' => 'signed in with code', 'manual' => 'by hand'][(string) $m?->method] ?? '',
                    $m?->checked_out_at?->setTimezone(self::TZ)->format('H:i') ?? '', (string) PhoneAttendance::missed($s, $m),
                ]), ',', '"', '');
            }
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        $this->audit->record('attendance.exported', $cohort, null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'sessions' => $sessions->count()], $by);

        return $csv;
    }

    public function pdf(Tenant $tenant, AttendanceSession $session, User $by): string
    {
        $session->loadMissing('cohort.facilitators', 'cohort.centre');
        $html = view('attendance.register', [
            'tenant' => $tenant, 'session' => $session, 'register' => Attendance::register($session),
            'facilitators' => $session->cohort->facilitators->pluck('name')->implode(', '), 'tz' => self::TZ,
        ])->render();
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4');
        $pdf->render();
        $this->audit->record('attendance.register_printed', $session, null, [], $by);

        return (string) $pdf->output();
    }

    /** A cell that a spreadsheet would run as a formula is kept as text. */
    private static function safe(string $v): string
    {
        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }
}
