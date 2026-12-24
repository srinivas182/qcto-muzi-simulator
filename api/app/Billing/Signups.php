<?php

declare(strict_types=1);

namespace App\Billing;

use App\Audit\AuditLogger;
use App\Branding\BrandingService;
use App\Identity\InvitationService;
use App\Models\BillingSetting;
use App\Models\Invitation;
use App\Models\Signup;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SignupDecided;
use App\Notifications\SignupLink;
use App\Sites\ProviderSite;
use App\Tenancy\ProviderAdmin;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * CP-3: onboarding a new academy.
 *
 * - **HQ link**: HQ sends a link; the academy fills in its details, centres, programmes and seats and sees the price;
 *   submitting it creates the academy at once.
 * - **Public sign-up** (when HQ turns it on in the price list): the same form, then "HQ is checking your details";
 *   HQ approves or turns it down.
 *
 * Creating the academy makes its sub-domain, invites its admin and issues one invoice for the whole cart. Paying
 * the invoice opens the centres, seats and bundles (PlanCheckout); an "on account" academy opens at once.
 */
final class Signups
{
    public const LINK_DAYS = 30;

    public function __construct(
        private readonly PlanPricing $pricing,
        private readonly PlanCheckout $checkout,
        private readonly ProviderAdmin $providers,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /** @return array{signup: Signup, url: string} */
    public function invite(string $email, ?string $name, ?string $academy, bool $onAccount, User $actor): array
    {
        $token = Str::random(48);
        $signup = Signup::query()->create([
            'source' => Signup::HQ_LINK, 'token_hash' => hash('sha256', $token), 'status' => Signup::INVITED, 'email' => strtolower($email), 'name' => $name,
            'academy' => array_filter(['name' => $academy]), 'on_account' => $onAccount, 'created_by' => $actor->id, 'expires_at' => now()->addDays(self::LINK_DAYS),
        ]);
        $url = 'https://admin.'.config('tenancy.platform_domain').'/start/'.$token;
        Notification::route('mail', $signup->email)->notify(new SignupLink($url, self::LINK_DAYS));
        $this->platformAudit('signups.invited', $signup, ['email' => $signup->email], $actor);

        return ['signup' => $signup, 'url' => $url];
    }

    /** The open HQ link for a token, or 404. */
    public function byToken(string $token): Signup
    {
        $signup = Signup::query()->where('token_hash', hash('sha256', $token))->first();
        if ($signup === null || $signup->status !== Signup::INVITED || ($signup->expires_at !== null && $signup->expires_at->isPast())) {
            throw new NotFoundHttpException('This link has expired or was already used. Ask HQ for a new one.');
        }

        return $signup;
    }

    public static function publicOpen(): bool
    {
        return BillingSetting::current()->public_signup;
    }

    /**
     * Price the form and save it. An HQ link creates the academy at once; a public sign-up waits for HQ.
     *
     * @param  array{academy: array<string, mixed>, name: string, email: string, phone?: string|null, password?: string|null, payment?: string, website?: array<string, mixed>, centres: list<array{ref: string, name: string, town?: string|null}>, cart: list<array<string, mixed>>}  $data
     */
    public function submit(?Signup $link, array $data): Signup
    {
        if ($link === null && ! self::publicOpen()) {
            throw new NotFoundHttpException('Sign-up is by invitation. Contact HQ to get a link.');
        }
        $slug = $this->assertSlug((string) ($data['academy']['slug'] ?? $data['academy']['name']));
        $email = strtolower($link !== null ? $link->email : $data['email']);
        if ($link === null && Signup::query()->where('email', $email)->where('status', Signup::PENDING)->exists()) {
            throw ValidationException::withMessages(['email' => 'A sign-up with this email is already waiting for HQ.']);
        }
        $cart = $this->cart($data['centres'], $data['cart']);
        $trial = ($data['payment'] ?? 'pay') === 'trial';
        if ($trial) { // CP-5: a trial has nothing to pay; its price is shown only when HQ has set one
            $cart = array_values(array_filter($cart, fn ($i) => $i['type'] !== 'bundle'));
            PlanCheckout::assertTrial($cart);
            try {
                $quote = $this->pricing->quote(null, $cart);
            } catch (ValidationException) {
                $quote = null;
            }
        } else {
            $quote = $this->pricing->quote(null, $cart);
        }

        return DB::transaction(function () use ($link, $email, $data, $slug, $cart, $quote, $trial): Signup {
            $signup = $link ?? new Signup(['source' => Signup::PUBLIC]);
            $signup->fill([
                'status' => Signup::PENDING, 'email' => $email, 'name' => $data['name'],
                'academy' => ['name' => trim((string) $data['academy']['name']), 'slug' => $slug] + array_filter(array_intersect_key($data['academy'], array_flip(['registration_number', 'accreditation_number', 'vat_number', 'address'])) + ['phone' => $data['phone'] ?? null, 'website' => $data['website'] ?? null]),
                // OB-1: the admin's chosen password, hashed, until the academy (and the admin account) exists
                'admin_password' => isset($data['password']) && $data['password'] !== '' ? Hash::make((string) $data['password']) : $signup->admin_password,
                'centres' => $data['centres'], 'cart' => $cart, 'quote' => $quote, 'trial' => $trial, 'submitted_at' => now(),
            ])->save();
            $this->platformAudit('signups.submitted', $signup, ['source' => $signup->source, 'trial' => $trial, 'total_cents' => $quote['total_cents'] ?? 0]);

            // CP-5: an HQ link, and a public sign-up unless HQ asks to approve each one, create the academy at once.
            if ($signup->source === Signup::HQ_LINK || ! BillingSetting::current()->signup_approval) {
                /** @var User $actor */
                $actor = $this->context->runAs(null, fn () => $signup->created_by !== null
                    ? User::query()->findOrFail($signup->created_by)
                    : User::query()->whereNull('tenant_id')->whereHas('roles', fn ($q) => $q->where('key', 'super_admin'))->orderBy('created_at')->firstOrFail(), platform: true);

                return $this->approve($signup, $actor, null);
            }

            return $signup;
        });
    }

    /** Create the academy, invite its admin and issue the invoice for its cart. */
    public function approve(Signup $signup, User $actor, ?bool $onAccount): Signup
    {
        if ($signup->status !== Signup::PENDING) {
            throw ValidationException::withMessages(['status' => 'Only a sign-up waiting for HQ can be approved.']);
        }

        return DB::transaction(function () use ($signup, $actor, $onAccount): Signup {
            $onAccount ??= $signup->on_account;
            $academy = $signup->academy;
            $created = $this->providers->create([
                'name' => $academy['name'], 'slug' => $academy['slug'], 'registration_number' => $academy['registration_number'] ?? null,
                'accreditation_number' => $academy['accreditation_number'] ?? null, 'vat_number' => $academy['vat_number'] ?? null, 'address' => $academy['address'] ?? [],
                'contact_email' => $signup->email, 'billing_email' => $signup->email,
                'contact_phone' => $academy['phone'] ?? null, 'payment_terms' => $onAccount ? ['mode' => 'on_account', 'days' => 30] : ['mode' => 'pay_first', 'days' => 0],
            ], (string) ($signup->name ?? $academy['name']), $signup->email, $actor, mainCampus: false);
            $tenant = $created['tenant'];
            // WT-2: the website design and colours chosen at sign-up; the starter site was published with the tenant.
            $this->applyWebsite($tenant, (array) ($academy['website'] ?? []));
            // OB-1: the admin chose a password and proved the email with a code at sign-up, so the account is ready now.
            if ($signup->admin_password !== null) {
                $this->context->runAs($tenant, function () use ($signup): void {
                    $invitation = Invitation::query()->whereRaw('lower(email) = ?', [mb_strtolower($signup->email)])->whereNull('accepted_at')->latest()->first();
                    if ($invitation instanceof Invitation) {
                        $admin = app(InvitationService::class)->accept($invitation, ['password' => $signup->admin_password, 'consents' => array_fill_keys(array_keys(config('identity.consents', [])), true)], request());
                        // OB-11 (Varad #13): the mobile number proved with a code at sign-up also signs the admin in
                        // ("Sign in with phone"); before, the account had only the email, so every phone code failed.
                        $phone = $signup->academy['phone'] ?? null;
                        if (is_string($phone) && $phone !== '' && $admin->phone === null
                            && ! User::query()->where('phone', $phone)->whereKeyNot($admin->getKey())->exists()) {
                            $admin->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();
                        }
                    }
                });
                $signup->admin_password = null;
            }
            if ($signup->trial) {
                $this->checkout->trial($tenant, $signup->cart, $actor);
            } else {
                $this->checkout->order($tenant, $signup->cart, $actor);
            }
            $signup->update(['status' => Signup::APPROVED, 'created_tenant_id' => $tenant->id, 'on_account' => $onAccount, 'decided_by' => $actor->id, 'decided_at' => now(), 'token_hash' => null]);
            $this->platformAudit('signups.approved', $signup, ['tenant' => $tenant->slug, 'on_account' => $onAccount], $actor);

            return $signup;
        });
    }

    /** @param array<string, mixed> $website */
    private function applyWebsite(Tenant $tenant, array $website): void
    {
        $layout = $website['layout'] ?? null;
        $colours = array_filter(['primary' => $website['primary'] ?? null, 'accent' => $website['accent'] ?? null], 'is_string');
        $this->context->runAs($tenant, function () use ($tenant, $layout, $colours): void {
            if ($colours !== []) {
                app(BrandingService::class)->update($tenant, $colours + (isset($colours['primary']) ? ['nav' => $colours['primary']] : []));
            }
            if (is_string($layout) && in_array($layout, ProviderSite::THEMES, true) && is_array($tenant->site)) {
                $tenant->site = ['layout' => $layout] + $tenant->site;
                $tenant->save();
            }
        });
    }

    public function reject(Signup $signup, string $reason, User $actor): Signup
    {
        if ($signup->status !== Signup::PENDING) {
            throw ValidationException::withMessages(['status' => 'Only a sign-up waiting for HQ can be turned down.']);
        }
        $signup->update(['status' => Signup::REJECTED, 'reason' => $reason, 'decided_by' => $actor->id, 'decided_at' => now(), 'token_hash' => null]);
        Notification::route('mail', $signup->email)->notify(new SignupDecided((string) ($signup->academy['name'] ?? 'your academy'), $reason));
        $this->platformAudit('signups.rejected', $signup, ['reason' => $reason], $actor);

        return $signup;
    }

    /** @return array<string, mixed> */
    public function present(Signup $s): array
    {
        return [
            'id' => $s->id, 'source' => $s->source, 'status' => $s->status, 'email' => $s->email, 'name' => $s->name, 'academy' => $s->academy,
            'centres' => $s->centres, 'quote' => $s->quote, 'on_account' => $s->on_account, 'trial' => $s->trial, 'reason' => $s->reason,
            'tenant' => $s->tenant !== null ? ['slug' => $s->tenant->slug, 'name' => $s->tenant->name] : null,
            'submitted_at' => $s->submitted_at?->toIso8601String(), 'created_at' => $s->created_at?->toIso8601String(), 'expires_at' => $s->expires_at?->toIso8601String(),
        ];
    }

    private function assertSlug(string $raw): string
    {
        $slug = Str::slug($raw);
        if ($slug === '' || in_array($slug, TenantResolver::reservedSubdomains(), true) || Tenant::withTrashed()->where('slug', $slug)->exists()
            || Signup::query()->where('status', Signup::PENDING)->where('academy->slug', $slug)->exists()) {
            throw ValidationException::withMessages(['academy.slug' => 'This web address is not available. Choose another.']);
        }

        return $slug;
    }

    /**
     * The cart a new academy buys: a centre plan for every centre it named, plus its seats and bundles.
     *
     * @param  list<array{ref: string, name: string, town?: string|null}>  $centres
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function cart(array $centres, array $items): array
    {
        if ($centres === []) {
            throw ValidationException::withMessages(['centres' => 'Add at least one training centre.']);
        }
        $cart = array_map(fn (array $c) => ['type' => 'centre', 'ref' => $c['ref'], 'name' => $c['name'], 'town' => $c['town'] ?? null], $centres);
        foreach ($items as $item) {
            if (in_array($item['type'] ?? null, ['seats', 'bundle'], true)) {
                $cart[] = $item;
            }
        }
        if (! collect($cart)->contains(fn ($i) => $i['type'] === 'seats' && (int) ($i['seats'] ?? 0) > 0)) {
            throw ValidationException::withMessages(['cart' => 'Choose at least one programme and its seats.']);
        }

        return $cart;
    }

    /** @param array<string, mixed> $meta */
    private function platformAudit(string $action, Signup $signup, array $meta, ?User $actor = null): void
    {
        $this->context->runAs(null, fn () => $this->audit->record($action, $signup, null, $meta, $actor), platform: true);
    }
}
