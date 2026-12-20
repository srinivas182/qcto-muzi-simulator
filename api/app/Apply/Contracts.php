<?php

declare(strict_types=1);

namespace App\Apply;

use App\Audit\AuditLogger;
use App\Documents\GeneratedDocuments;
use App\Documents\SigningEvidence;
use App\Identity\Messaging\SmsChannel;
use App\Identity\OtpService;
use App\Identity\PhoneNumber;
use App\Learners\LearnerDirectory;
use App\Mail\MailBrand;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\LearnerBankAccount;
use App\Models\Project;
use App\Models\SignatureRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlatformMessage;
use App\Notifications\ProjectDeadlineReminder;
use App\Tenancy\DomainService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * U7-3c (Srini, 18 Dec 2026): contracting. The learnership agreement (and the employment contract, except for skills
 * programmes) are filled from the records and signed by the learner, the employer and the provider. Each signer
 * opens their own link with a one-time code to their phone, types their name and shares their location (no
 * location, no signature). Abroad or far from the centre still signs, and the provider is alerted. A signer without
 * a location on their device signs in person, confirmed by a centre manager. The learner is invited only when
 * every signature is in.
 */
final class Contracts
{
    public const LINK_DAYS = 14;

    public const SESSION_HOURS = 2;

    public const FAR_KM = 50;

    public function __construct(
        private readonly GeneratedDocuments $documents,
        private readonly OtpService $otp,
        private readonly SmsChannel $sms,
        private readonly LearnerDirectory $learners,
        private readonly AuditLogger $audit,
    ) {}

    /** @return list<string> */
    public static function kinds(?Project $project): array
    {
        return $project !== null && $project->type === 'skills_programme' ? ['learnership_agreement'] : ['learnership_agreement', 'employment_contract'];
    }

    /** Start (or restart) contracting. Refused, with what is missing, while a required field is empty. */
    public function start(Tenant $tenant, Enrolment $e, User $actor): Contract
    {
        $e->loadMissing(['learner', 'cohort.centre', 'cohort.version', 'programme']);
        $project = $e->cohort->project_id !== null ? Project::query()->find($e->cohort->project_id) : null;
        $kinds = self::kinds($project);
        $missing = [];
        foreach ($kinds as $kind) {
            $m = $this->documents->missingFor($kind, null, $e);
            if ($m === null) {
                $missing[] = "No published template for {$kind}";
            } else {
                array_push($missing, ...$m);
            }
        }
        $company = $e->company_id !== null ? Company::query()->find($e->company_id) : null;
        $signers = [
            ['role' => 'learner', 'name' => $e->learner->fullName(), 'phone' => $e->learner->phone, 'email' => $e->learner->email],
            ['role' => 'employer', 'name' => $company->contact_name ?? '', 'phone' => $company?->contact_phone, 'email' => $company?->contact_email],
            ['role' => 'provider', 'name' => $actor->name, 'phone' => $actor->phone, 'email' => $actor->email],
        ];
        if ($company === null) {
            $missing[] = 'The learner is not with a company yet (Projects → Contracting companies)';
        }
        foreach ($signers as $s) {
            if ($s['name'] === '' || PhoneNumber::normalise((string) $s['phone']) === null) {
                $missing[] = "A name and cell number for the {$s['role']} signer";
            }
        }
        if ($missing !== []) {
            throw ValidationException::withMessages(['missing' => array_values(array_unique($missing))]);
        }

        return DB::transaction(function () use ($tenant, $e, $actor, $kinds, $signers): Contract {
            Contract::query()->where('enrolment_id', $e->id)->where('status', 'signing')->update(['status' => 'cancelled']);
            $contract = Contract::query()->create(['enrolment_id' => $e->id, 'status' => 'signing', 'kinds' => $kinds, 'started_by' => $actor->id]);
            foreach ($signers as $s) {
                $this->request($tenant, $contract, $s['role'], $s['name'], (string) PhoneNumber::normalise((string) $s['phone']), $s['email']);
            }
            $e->update(['contract_status' => 'pending']);
            $this->audit->record('contract.started', $contract, null, ['kinds' => $kinds], $actor);

            return $contract;
        });
    }

    private function request(Tenant $tenant, Contract $c, string $role, string $name, string $phone, ?string $email): SignatureRequest
    {
        $token = Str::random(40);
        $r = SignatureRequest::query()->create(['contract_id' => $c->id, 'role' => $role, 'name' => $name, 'phone' => $phone, 'email' => $email,
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::LINK_DAYS)]);
        $this->send($tenant, $r, $token);

        return $r;
    }

    /** A new link for a signer (the old one stops working). */
    public function resend(Tenant $tenant, SignatureRequest $r, ?User $actor): void
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['request' => 'This person has already signed.']);
        }
        $token = Str::random(40);
        $r->update(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::LINK_DAYS)]);
        $this->send($tenant, $r, $token);
        $this->audit->record('contract.link_resent', $r, null, ['role' => $r->role], $actor);
    }

    private function send(Tenant $tenant, SignatureRequest $r, string $token): void
    {
        $url = 'https://'.DomainService::primaryHost($tenant).'/sign/'.$token;
        $text = "{$tenant->name}: please read and sign your learnership documents: {$url} (a code will be sent to this phone).";
        try {
            if ($this->sms->isConfigured()) {
                $this->sms->sendText($r->phone, $text);
            } elseif ($r->email !== null) {
                // OB-5: a branded, personal email instead of plain text.
                $first = trim((string) (preg_split('/\s+/', trim((string) $r->name))[0] ?? ''));
                MailBrand::as($tenant, fn () => Notification::route('mail', (string) $r->email)->notify(new PlatformMessage(
                    "Documents to sign from {$tenant->name}", $first !== '' ? "Hi {$first}," : 'Hello,',
                    ["**{$tenant->name}** has sent you learnership documents to read and sign.", 'Open the link, read each document, and sign on your phone or computer. We send a code to your phone first, so only you can sign.'],
                    'Read and sign', $url, ['The link works for '.self::LINK_DAYS.' days. If you have questions, reply to this email or contact the academy.'])));
            }
        } catch (Throwable $e) {
            report($e);
        }
        $r->update(['sent_at' => now()]);
        Cache::put('sign-link:'.$r->id, $url, now()->addDays(self::LINK_DAYS)); // shown to the provider to share by hand when no SMS is set up
    }

    public function link(string $token): ?SignatureRequest
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $r = SignatureRequest::query()->with('contract.enrolment')->where('token_hash', hash('sha256', $token))->first();

        return $r === null || $r->status === 'cancelled' || $r->contract->status === 'cancelled' || $r->expires_at->isPast() ? null : $r;
    }

    public function sendCode(SignatureRequest $r): void
    {
        $this->otp->send($r->phone, 'sign:'.$r->id);
    }

    public function verify(SignatureRequest $r, string $code): string
    {
        if (! $this->otp->verify($r->phone, 'sign:'.$r->id, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $session = Str::random(48);
        Cache::put('sign-session:'.hash('sha256', $session), $r->id, now()->addHours(self::SESSION_HOURS));

        return $session;
    }

    public function sessionValid(SignatureRequest $r, ?string $session): bool
    {
        return $session !== null && $session !== '' && Cache::get('sign-session:'.hash('sha256', $session)) === $r->id;
    }

    /** @return list<array{id: string, number: string, title: string}> the drafts the signer reads (made fresh) */
    public function drafts(SignatureRequest $r): array
    {
        $e = $r->contract->enrolment->loadMissing(['learner', 'cohort.centre', 'cohort.version', 'programme']);
        $starter = User::query()->find($r->contract->started_by) ?? throw ValidationException::withMessages(['contract' => 'This contract has no owner.']);
        $out = [];
        foreach ($r->contract->kinds as $kind) {
            $doc = $this->documents->make($kind, null, $e, [], false, $starter);
            $out[] = ['id' => $doc->id, 'number' => $doc->number, 'title' => $doc->version->template->title];
        }
        Cache::put('sign-drafts:'.$r->id, array_column($out, 'id'), now()->addHours(self::SESSION_HOURS));

        return $out;
    }

    /** Whether a document is one this signer was shown. */
    public function mayRead(SignatureRequest $r, GeneratedDocument $doc): bool
    {
        return in_array($doc->id, (array) Cache::get('sign-drafts:'.$r->id, []), true);
    }

    /**
     * Sign. Location is required; abroad or far from the centre signs and alerts the provider.
     *
     * @param  array{name: string, latitude: float, longitude: float, accuracy?: int|null, bank?: array{holder: string, bank: string, account: string, branch: string, type: string}|null}  $in
     */
    public function sign(Tenant $tenant, SignatureRequest $r, array $in, ?string $ip, ?User $confirmedBy = null): SignatureRequest
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['name' => 'This has already been signed.']);
        }
        if (! IdReader::sameName($in['name'], $r->name) && ! $this->containsName($in['name'], $r->name)) {
            throw ValidationException::withMessages(['name' => "Type your full name as it is on the documents: {$r->name}."]);
        }
        $lat = $in['latitude'];
        $lng = $in['longitude'];
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw ValidationException::withMessages(['latitude' => 'Share your location to sign.']);
        }
        $project = $r->contract->enrolment->cohort->project_id !== null ? Project::query()->find($r->contract->enrolment->cohort->project_id) : null;
        if ($r->role === 'learner' && $project?->allowance_cents !== null && empty($in['bank']) && ! LearnerBankAccount::query()->where('learner_id', $r->contract->enrolment->learner_id)->exists()) {
            throw ValidationException::withMessages(['bank' => 'Add the bank account your allowance is paid into.']);
        }
        $centre = $r->contract->enrolment->cohort->centre;
        $distance = $centre->latitude !== null && $centre->longitude !== null ? (int) round(self::km($lat, $lng, (float) $centre->latitude, (float) $centre->longitude)) : null;
        $limit = (int) ($tenant->settings['sign_distance_km'] ?? self::FAR_KM);
        $abroad = $lat < -35.2 || $lat > -22.0 || $lng < 16.3 || $lng > 33.0;
        $flag = $confirmedBy !== null ? 'in_person' : ($abroad ? 'abroad' : ($distance !== null && $distance > $limit ? 'far' : null));

        DB::transaction(function () use ($r, $in, $ip, $lat, $lng, $distance, $flag, $confirmedBy): void {
            // 5c-S: the full signing record (seconds, IP, device, location, how the signer proved who they are).
            $evidence = SigningEvidence::capture(request(), ['latitude' => $lat, 'longitude' => $lng, 'accuracy' => $in['accuracy'] ?? null],
                $confirmedBy !== null ? 'phone_code' : 'link_code', PhoneNumber::mask($r->phone).($confirmedBy !== null ? ', in person with '.$confirmedBy->name : ''));
            $evidence['ip'] = $ip ?? $evidence['ip'];
            $r->update(['evidence' => $evidence, 'status' => 'signed', 'signed_name' => trim($in['name']), 'signed_at' => now(), 'ip' => $ip, 'latitude' => round($lat, 4), 'longitude' => round($lng, 4),
                'accuracy_m' => isset($in['accuracy']) ? (int) $in['accuracy'] : null, 'distance_km' => $distance, 'location_flag' => $flag, 'confirmed_by' => $confirmedBy?->id]);
            if ($r->role === 'learner' && ! empty($in['bank'])) {
                $b = $in['bank'];
                $account = preg_replace('/\D/', '', $b['account']) ?? '';
                if (strlen($account) < 6 || strlen($account) > 16) {
                    throw ValidationException::withMessages(['bank.account' => 'Enter the account number (digits only).']);
                }
                LearnerBankAccount::query()->updateOrCreate(['learner_id' => $r->contract->enrolment->learner_id], [
                    'details_encrypted' => ['holder' => trim($b['holder']), 'bank' => trim($b['bank']), 'account' => $account, 'branch' => trim($b['branch']), 'type' => trim($b['type'])],
                    'account_last4' => substr($account, -4), 'bank' => mb_substr(trim($b['bank']), 0, 60)]);
            }
        });
        $this->audit->record('contract.signed', $r, null, ['role' => $r->role, 'flag' => $flag, 'distance_km' => $distance], $confirmedBy);
        if (in_array($flag, ['far', 'abroad'], true)) {
            $this->alert($tenant, $r, $flag, $distance);
        }
        $this->finishIfDone($tenant, $r->contract->refresh());

        return $r->refresh();
    }

    /** A centre manager confirms an in-person signature (the signer's device gives no location). */
    public function sendInPersonCode(SignatureRequest $r): void
    {
        $this->otp->send($r->phone, 'sign:'.$r->id);
    }

    /** @param array{name: string, code: string, latitude: float, longitude: float, accuracy?: int|null} $in */
    public function signInPerson(Tenant $tenant, SignatureRequest $r, array $in, User $manager, ?string $ip): SignatureRequest
    {
        if (! $this->otp->verify($r->phone, 'sign:'.$r->id, $in['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }

        return $this->sign($tenant, $r, ['name' => $in['name'], 'latitude' => $in['latitude'], 'longitude' => $in['longitude'], 'accuracy' => $in['accuracy'] ?? null], $ip, $manager);
    }

    private function finishIfDone(Tenant $tenant, Contract $c): void
    {
        $requests = $c->requests()->where('status', '!=', 'cancelled')->get();
        if ($c->status !== 'signing' || $requests->contains(fn (SignatureRequest $x) => $x->status !== 'signed')) {
            return;
        }
        $e = $c->enrolment->loadMissing(['learner', 'cohort.centre', 'cohort.version', 'programme']);
        $starter = User::query()->findOrFail($c->started_by);
        $extra = [];
        foreach ($requests as $x) {
            // 5c-S: the signing record under each signature (the date was UTC before; now South African time, to the second).
            $extra['sign.'.$x->role] = "{$x->signed_name}: ".SigningEvidence::line($x->evidence ?? ['location' => 'shared', 'lat' => $x->latitude, 'lng' => $x->longitude, 'accuracy_m' => $x->accuracy_m, 'method' => 'link_code', 'proof' => PhoneNumber::mask($x->phone)], 'Signed', $x->signed_at, $x->ip);
            $extra['date.'.$x->role.'_signed'] = $x->signed_at?->format('Y-m-d');
        }
        $ids = [];
        foreach ($c->kinds as $kind) {
            $ids[] = $this->documents->make($kind, null, $e, [], true, $starter, $extra)->id;
        }
        $c->update(['status' => 'signed', 'signed_at' => now(), 'final_ids' => $ids]);
        $e->update(['contract_status' => 'signed']);
        $this->audit->record('contract.completed', $c, null, ['documents' => count($ids)], $starter);
        if ($e->learner->user_id === null) {
            try {
                $this->learners->invite($tenant, $e->learner, $starter); // the learner starts once the contract is signed
            } catch (Throwable $ex) {
                report($ex);
            }
        }
    }

    private function alert(Tenant $tenant, SignatureRequest $r, string $flag, ?int $distance): void
    {
        $where = $flag === 'abroad' ? 'outside South Africa' : "{$distance} km from the centre";
        $people = User::query()->where('status', User::STATUS_ACTIVE)->get()->filter(fn (User $u) => $u->hasPermission('learners.manage'));
        $url = 'https://'.DomainService::primaryHost($tenant).'/admin/projects';
        foreach ($people as $p) {
            Notification::send($p, new ProjectDeadlineReminder("Signed {$where}: {$r->name}", "{$r->name} ({$r->role}) signed {$r->contract->enrolment->learner->fullName()}'s documents {$where}. Check that it was really them.", $url));
        }
    }

    private function containsName(string $typed, string $expected): bool
    {
        $t = array_filter(preg_split('/\s+/', strtoupper(trim($typed))) ?: []);
        $x = array_filter(preg_split('/\s+/', strtoupper(trim($expected))) ?: []);

        return $t !== [] && count(array_intersect($t, $x)) >= min(2, count($x));
    }

    private static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }

    /** @return array<string, mixed> the contract for the provider */
    public static function present(Contract $c): array
    {
        return ['id' => $c->id, 'status' => $c->status, 'kinds' => $c->kinds, 'signed_at' => $c->signed_at?->toIso8601String(), 'final_ids' => $c->final_ids ?? [],
            'signers' => $c->requests()->where('status', '!=', 'cancelled')->orderByRaw("CASE role WHEN 'learner' THEN 0 WHEN 'employer' THEN 1 ELSE 2 END")->get()->map(fn (SignatureRequest $r) => [
                'id' => $r->id, 'role' => $r->role, 'name' => $r->name, 'status' => $r->status, 'signed_at' => $r->signed_at?->toIso8601String(), 'flag' => $r->location_flag,
                'distance_km' => $r->distance_km, 'location' => $r->latitude !== null ? sprintf('%.3f, %.3f', (float) $r->latitude, (float) $r->longitude) : null,
                'link' => $r->status === 'pending' ? Cache::get('sign-link:'.$r->id) : null,
            ])->values()->all()];
    }
}
