<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\Passkey;
use App\Models\User;
use App\Notifications\TwoStepReset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * SEC-1d: who has two-step sign-in set up (counts; names only for the academy's own team or HQ's own staff), and the
 * reset for a lost phone: a TP admin resets their academy's people, HQ resets anyone. Every reset is audited and the
 * person is emailed.
 */
final class TwoStepAdmin
{
    public function __construct(private readonly AuditLogger $audit, private readonly KnownDevices $devices) {}

    /**
     * Active staff in the current scope (an academy's under row-level security; at HQ every academy's plus HQ).
     *
     * @return Builder<User>
     */
    public function staff(): Builder
    {
        return User::query()->where('status', User::STATUS_ACTIVE)
            ->where(fn (Builder $q) => $q->whereNull('tenant_id')->orWhereHas('roles', fn (Builder $r) => $r->where('key', '!=', 'learner')));
    }

    /**
     * @param  Builder<User>  $q
     * @return Builder<User>
     */
    public function setUp(Builder $q): Builder
    {
        return $q->where(fn (Builder $w) => $w->whereNotNull('two_factor_confirmed_at')
            ->orWhereExists(fn ($p) => $p->select(DB::raw(1))->from('passkeys')->whereColumn('passkeys.user_id', 'users.id')));
    }

    /** @return array{staff: int, set_up: int, not_set_up: int} */
    public function counts(?bool $hqOnly = null): array
    {
        $base = fn () => $this->staff()->when($hqOnly === true, fn ($q) => $q->whereNull('tenant_id'));
        $staff = $base()->count();
        $set = $this->setUp($base())->count();

        return ['staff' => $staff, 'set_up' => $set, 'not_set_up' => $staff - $set];
    }

    /**
     * People still to set it up, by name (own academy, or HQ's own staff at HQ).
     *
     * @return list<array{id: string, name: string}>
     */
    public function waiting(bool $hq): array
    {
        $set = $this->setUp($this->staff())->select('users.id');

        return $this->staff()->when($hq, fn ($q) => $q->whereNull('tenant_id'))->whereNotIn('users.id', $set)
            ->orderBy('name')->limit(200)->get(['id', 'name'])
            ->map(fn (User $u): array => ['id' => (string) $u->id, 'name' => (string) $u->name])->values()->all();
    }

    /** Clear two-step sign-in for someone who lost their phone: they set it up again at their next sign-in. */
    public function reset(User $person, User $actor): void
    {
        if ($person->is($actor)) {
            throw ValidationException::withMessages(['user' => 'Ask another admin to reset your own two-step sign-in.']);
        }
        DB::transaction(function () use ($person): void {
            $person->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
            Passkey::query()->where('user_id', $person->id)->delete();
            $this->devices->forgetTrust($person);
            $person->tokens()->delete();
        });
        $this->audit->record('auth.two_step_reset', $person, null, ['by' => $actor->id], $actor);
        try {
            if ($person->email !== null) {
                $person->notify(new TwoStepReset((string) $actor->name));
            }
        } catch (Throwable $e) {
            Log::warning('Two-step reset email not sent', ['user' => $person->id, 'error' => $e->getMessage()]);
        }
    }
}
