<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Learning\LearnerNotices;
use App\Mail\MailBrand;
use App\Messaging\TextMessages;
use App\Models\AttendanceDevice;
use App\Models\Enrolment;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\CheckInPhoneApproved;
use App\Tenancy\DomainService;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * OB-14 (Varad, 25 Dec 2026): when a facilitator approves a learner's check-in phone, the learner is told by SMS or
 * WhatsApp and by email, in their language. The learner home also shows it (from the phone's approval date).
 * Only the learner's first name, the academy and a link are sent.
 */
final class PhoneApprovedNotice
{
    public const TEXT = [
        'en' => '{academy}: Hi {name}, your check-in phone is approved. At class, scan the code on the screen to check in: {url}',
        'af' => '{academy}: Hallo {name}, jou inmeldfoon is goedgekeur. Skandeer in die klas die kode op die skerm om in te meld: {url}',
        'zu' => '{academy}: Sawubona {name}, ifoni yakho yokungena igunyaziwe. Ekilasini, skena ikhodi esesikrinini ukuze ungene: {url}',
        'xh' => '{academy}: Molo {name}, ifowuni yakho yokungena iphunyeziwe. Eklasini, skena ikhowudi esesikrinini ukuze ungene: {url}',
    ];

    public function __construct(private readonly TextMessages $messages, private readonly AuditLogger $audit) {}

    public function send(AttendanceDevice $device, ?User $by = null): void
    {
        $learner = $device->learner;
        $tenant = Tenant::query()->find($device->tenant_id);
        if ($tenant === null) {
            return;
        }
        $user = $learner->user;
        $locale = $user instanceof User && in_array($user->locale, ['zu', 'xh', 'af'], true) ? $user->locale : 'en';
        $first = strtok($learner->first_names, ' ') ?: $learner->first_names;
        $url = 'https://'.DomainService::primaryHost($tenant).'/learn/check-in';
        $sent = [];
        if ($learner->phone !== null) {
            try {
                $sent[] = $this->messages->send($learner->phone, strtr(self::TEXT[$locale], ['{academy}' => $tenant->name, '{name}' => $first, '{url}' => $url]), $locale);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $email = $learner->email ?? ($user instanceof User ? $user->email : null);
        if ($email !== null && $email !== '') {
            try {
                MailBrand::as($tenant, fn () => Notification::route('mail', $email)->notify(new CheckInPhoneApproved($tenant->name, $first, $device->label, $url, $locale)));
                $sent[] = 'email';
            } catch (Throwable $e) {
                report($e);
            }
        }
        // OB-17: also in the learner's inbox (the bell on their home), on their current class.
        $enrolment = Enrolment::query()->where('learner_id', $learner->id)->whereIn('status', Enrolment::CURRENT)->latest('created_at')->first();
        if ($enrolment !== null) {
            LearnerNotices::bell($enrolment, 'phone_approved', $by);
            $sent[] = 'bell';
        }
        $this->audit->record('attendance.phone_approved_notice', $device, null, ['learner' => $learner->id, 'sent' => $sent]);
    }
}
