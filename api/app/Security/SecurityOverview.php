<?php

declare(strict_types=1);

namespace App\Security;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * SEC-4: what HQ → Security shows. Counts by kind (24 hours and 7 days), addresses blocked now, the most refused
 *
 * addresses, and the last 100 events. Account emails are masked (s***@example.co.za): enough to recognise a staff
 * member, not a list of learners' addresses (POPIA, minimal data).
 */
final class SecurityOverview
{
    public function __construct(private readonly TenantContext $context) {}

    /** @return array<string, mixed> */
    public function data(): array
    {
        return $this->context->runAs(null, function (): array {
            $counts = DB::table('security_events')->where('created_at', '>', now()->subDays(7))
                ->selectRaw("kind, count(*) filter (where created_at > now() - interval '1 day') as day, count(*) as week")
                ->groupBy('kind')->get();
            $kinds = ['login_failed', 'account_locked', 'blocked', 'trap', 'new_country', 'impossible_travel', 'bad_upload', 'virus'];
            $events = DB::table('security_events as e')->leftJoin('tenants as t', 't.id', '=', 'e.tenant_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->where('e.kind', '!=', 'sign_in')->orderByDesc('e.created_at')->limit(100)
                ->get(['e.id', 'e.kind', 'e.ip', 'e.country', 't.name as academy', 'u.email', 'e.detail', 'e.created_at']);

            return [
                'alert_email' => (string) config('identity.security_alert_email') !== '',
                'virus_scan' => (string) config('security.clamav.host') !== '', // SEC-5
                'counts' => array_map(fn (string $k) => [
                    'kind' => $k,
                    'day' => (int) ($counts->firstWhere('kind', $k)->day ?? 0),
                    'week' => (int) ($counts->firstWhere('kind', $k)->week ?? 0),
                ], $kinds),
                'blocks' => DB::table('ip_blocks')->whereNull('lifted_at')->where('until', '>', now())
                    ->selectRaw('ip, max(until) as until, (array_agg(reason order by created_at desc))[1] as reason')->groupBy('ip')->orderByDesc('until')->limit(200)->get()
                    ->map(fn (object $b) => ['ip' => (string) $b->ip, 'reason' => (string) $b->reason, 'until' => (string) date(DATE_ATOM, (int) strtotime((string) $b->until))])->all(),
                'top' => DB::table('security_events')->where('created_at', '>', now()->subDay())->whereIn('kind', ['login_failed', 'trap'])->whereNotNull('ip')
                    ->selectRaw('ip, count(*) as count')->groupBy('ip')->orderByDesc('count')->limit(10)->get()
                    ->map(fn (object $r) => ['ip' => (string) $r->ip, 'count' => (int) $r->count])->all(),
                'events' => $events->map(fn (object $e) => [
                    'id' => (string) $e->id, 'kind' => (string) $e->kind, 'ip' => $e->ip, 'country' => $e->country, 'academy' => $e->academy,
                    'who' => self::mask($e->email), 'detail' => $e->detail === null ? null : json_decode((string) $e->detail, true),
                    'at' => (string) date(DATE_ATOM, (int) strtotime((string) $e->created_at)),
                ])->all(),
            ];
        }, platform: true);
    }

    public static function mask(mixed $email): ?string
    {
        if (! is_string($email) || ! str_contains($email, '@')) {
            return null;
        }
        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 1).'***@'.$domain;
    }
}
