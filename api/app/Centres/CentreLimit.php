<?php

declare(strict_types=1);

namespace App\Centres;

use App\Models\User;
use App\Projects\CentreScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * CS-2: the centres the signed-in person may work with in this request, enforced on the server by the
 * `centre` model scopes (centres, classes, applications, attendance, class sessions, learners, interviews) and by
 * the enrolment route check. Null means every centre: people on an academy-wide role, learners, HQ, queued jobs
 * and console commands.
 *
 * An academy-wide person can narrow their own view to one centre with the `X-Centre` header (the web's
 * "All centres / one centre" picker); a centre-limited person can only narrow within their centres.
 */
final class CentreLimit
{
    public const HEADER = 'X-Centre';

    private int $off = 0;

    /**
     * The centres in force (with the picker applied), or null for every centre.
     *
     * @return list<string>|null
     */
    public function ids(): ?array
    {
        $allowed = $this->allowed();
        $chosen = $this->chosen();
        if ($chosen === null) {
            return $allowed;
        }

        return $allowed === null || in_array($chosen, $allowed, true) ? [$chosen] : $allowed;
    }

    /**
     * The centres this person works in, ignoring the picker; null for every centre.
     *
     * @return list<string>|null
     */
    public function allowed(): ?array
    {
        if ($this->off > 0 || app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }
        $user = Auth::user();
        if (! $user instanceof User) {
            return null;
        }
        $request = request();
        $key = 'centre_limit:'.$user->id;
        if (! $request->attributes->has($key)) {
            $this->off++; // the role lookup itself must not be limited
            try {
                $request->attributes->set($key, CentreScope::ids($user));
            } finally {
                $this->off--;
            }
        }
        /** @var list<string>|null $ids */
        $ids = $request->attributes->get($key);

        return $ids;
    }

    /** Whether a centre is open to this person (null centre: only for academy-wide people). */
    public function allows(?string $centreId): bool
    {
        $ids = $this->allowed();

        return $ids === null || ($centreId !== null && in_array($centreId, $ids, true));
    }

    /**
     * Run a check that must see every centre (duplicate ID numbers, seat counts).
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function without(callable $fn): mixed
    {
        $this->off++;
        try {
            return $fn();
        } finally {
            $this->off--;
        }
    }

    private function chosen(): ?string
    {
        $value = request()->header(self::HEADER);

        return is_string($value) && Str::isUuid($value) ? strtolower($value) : null;
    }
}
