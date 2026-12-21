<?php

declare(strict_types=1);

namespace App\Sites;

use App\Audit\AuditLogger;
use App\Models\Centre;
use App\Models\LicencePool;
use App\Models\Programme;
use App\Models\User;
use App\Projects\CentreScope;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * WT-4: a centre's own page on the academy website. Centre staff write a short story, opening hours, a WhatsApp number
 * and a photo; the platform adds the facts (address, phone, the programmes this centre has seats for). A centre manager
 * edits only the centres on their role; provider-wide staff edit every centre.
 */
final class CentrePages
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function assertCanEdit(User $actor, Centre $centre): void
    {
        $scope = CentreScope::ids($actor);
        if ($scope !== null && ! in_array($centre->id, $scope, true)) {
            throw new AccessDeniedHttpException('You can edit only your own centre’s page.');
        }
    }

    /** @return array{show: bool, about: string, hours: string, whatsapp: string, photo: string|null} */
    public static function page(Centre $centre): array
    {
        $p = (array) ($centre->page ?? []);

        return ['show' => (bool) ($p['show'] ?? true), 'about' => (string) ($p['about'] ?? ''), 'hours' => (string) ($p['hours'] ?? ''),
            'whatsapp' => (string) ($p['whatsapp'] ?? ''), 'photo' => isset($p['photo']) && is_string($p['photo']) ? $p['photo'] : null];
    }

    public static function slug(Centre $centre): string
    {
        return Str::slug($centre->name) ?: 'centre';
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array{show: bool, about: string, hours: string, whatsapp: string, photo: string|null}
     */
    public function save(User $actor, Centre $centre, array $in): array
    {
        $this->assertCanEdit($actor, $centre);
        $photo = is_string($in['photo'] ?? null) && $in['photo'] !== '' ? $in['photo'] : null;
        if ($photo !== null && preg_match('#^/storage/sites/'.preg_quote($centre->tenant_id, '#').'/[0-9a-f]{24}\.(jpg|jpeg|png|webp)$#', $photo) !== 1) {
            throw ValidationException::withMessages(['photo' => 'Upload the picture here first.']);
        }
        $centre->page = [
            'show' => (bool) ($in['show'] ?? true),
            'about' => mb_substr(trim(is_scalar($in['about'] ?? null) ? (string) $in['about'] : ''), 0, 1200),
            'hours' => mb_substr(trim(is_scalar($in['hours'] ?? null) ? (string) $in['hours'] : ''), 0, 100),
            'whatsapp' => mb_substr(preg_replace('/[^0-9+ ]/', '', is_scalar($in['whatsapp'] ?? null) ? (string) $in['whatsapp'] : '') ?? '', 0, 20),
            'photo' => $photo,
        ];
        $centre->save();
        $this->audit->record('centre.page.updated', $centre, null, ['show' => $centre->page['show']], $actor);

        return self::page($centre);
    }

    /**
     * The centres shown on the website, with their page link.
     *
     * @return list<array{id: string, name: string, slug: string, page: array<string, mixed>}>
     */
    public static function listed(): array
    {
        return Centre::query()->orderBy('name')->get()->filter(fn (Centre $c) => self::page($c)['show'])
            ->map(fn (Centre $c) => ['id' => $c->id, 'name' => $c->name, 'slug' => self::slug($c), 'page' => self::page($c)])->values()->all();
    }

    public static function bySlug(string $slug): ?Centre
    {
        return Centre::query()->orderBy('name')->get()->first(fn (Centre $c) => self::slug($c) === $slug && self::page($c)['show']);
    }

    /**
     * Programmes this centre holds seats for, in the platform's order.
     *
     * @return list<string> programme codes
     */
    public static function programmes(Centre $centre): array
    {
        $ids = LicencePool::query()->where('centre_id', $centre->id)->whereIn('status', [LicencePool::ACTIVE, LicencePool::PENDING])->pluck('programme_id')->unique();

        return Programme::query()->whereIn('id', $ids)->orderBy('position')->pluck('code')->all();
    }
}
