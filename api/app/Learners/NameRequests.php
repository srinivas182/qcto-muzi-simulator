<?php

declare(strict_types=1);

namespace App\Learners;

use App\Audit\AuditLogger;
use App\Mail\MailBrand;
use App\Models\Learner;
use App\Models\NameRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlatformMessage;
use App\Tenancy\DomainService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * 5c-3 (Srini: "Student Srini is not my name"): a learner cannot change their own legal name (it must match their ID
 * for QCTO); they ask the academy, which checks it against the ID and approves or declines. Everything is audited.
 */
final class NameRequests
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function ask(Tenant $tenant, Learner $l, string $first, string $surname, string $reason, User $by): NameRequest
    {
        $first = trim((string) preg_replace('/\s+/', ' ', $first));
        $surname = trim((string) preg_replace('/\s+/', ' ', $surname));
        if (mb_strlen($first) < 2 || mb_strlen($surname) < 2) {
            throw ValidationException::withMessages(['first_names' => 'Type your first names and surname exactly as on your ID.']);
        }
        if (mb_strtolower($first.' '.$surname) === mb_strtolower($l->first_names.' '.$l->surname)) {
            throw ValidationException::withMessages(['first_names' => 'That is already the name on your profile.']);
        }
        if (NameRequest::query()->where('learner_id', $l->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['first_names' => 'You already asked. Your academy will look at it soon.']);
        }
        $r = NameRequest::query()->create(['learner_id' => $l->id, 'first_names' => $first, 'surname' => $surname, 'reason' => mb_substr(trim($reason), 0, 300)]);
        $this->audit->record('learners.name_requested', $l, null, ['request' => $r->id], $by);
        $admins = User::query()->whereHas('roles', fn ($q) => $q->whereIn('key', ['tp_admin', 'centre_manager']))->where('status', 'active')->whereNotNull('email')->get();
        $url = 'https://'.DomainService::primaryHost($tenant).'/admin/learners?open='.$l->id;
        rescue(fn () => MailBrand::as($tenant, fn () => Notification::send($admins, new PlatformMessage("Name correction asked: {$l->fullName()}", 'Hello,',
            ["**{$l->fullName()}** asked to correct their name to **{$first} {$surname}**.", 'Reason: '.trim($reason), 'Check it against their ID, then approve or decline it on the learner\'s page.'],
            'Open the learner', $url))));

        return $r;
    }

    public function decide(NameRequest $r, bool $approve, ?string $note, User $by): NameRequest
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['request' => 'This request was already decided.']);
        }
        DB::transaction(function () use ($r, $approve, $note, $by): void {
            $r->update(['status' => $approve ? 'done' : 'declined', 'decided_by' => $by->id, 'decided_at' => now(), 'note' => $note !== null ? mb_substr(trim($note), 0, 300) : null]);
            if ($approve) {
                $l = $r->learner;
                $before = $l->fullName();
                $l->update(['first_names' => $r->first_names, 'surname' => $r->surname]);
                if ($l->user_id !== null) {
                    User::query()->whereKey($l->user_id)->update(['name' => $l->fullName()]);
                }
                $this->audit->record('learners.name_corrected', $l, null, ['from' => $before, 'to' => $l->fullName()], $by);
            } else {
                $this->audit->record('learners.name_declined', $r->learner, null, ['note' => $note], $by);
            }
        });

        return $r->refresh();
    }

    /** @return array{id: string, first_names: string, surname: string, reason: string, status: string, note: string|null, at: string}|null */
    public static function latest(Learner $l): ?array
    {
        $r = NameRequest::query()->where('learner_id', $l->id)->latest()->first();

        return $r === null ? null : ['id' => $r->id, 'first_names' => $r->first_names, 'surname' => $r->surname, 'reason' => $r->reason, 'status' => $r->status, 'note' => $r->note, 'at' => $r->created_at->toIso8601String()];
    }
}
