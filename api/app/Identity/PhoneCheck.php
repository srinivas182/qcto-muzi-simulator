<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\Application;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workplace;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * OPS-2 (pending since OB-5c: "+913511765" was saved before numbers were checked): the phone numbers an academy holds
 * that can't receive a code or a message. Learners, applicants (still open) and workplace mentors.
 *
 * - **fixable**: a valid number written another way (0821234567 → +27821234567); fixed in one go.
 * - **invalid**: not a number we can reach; the academy corrects it, here.
 *
 * The academy sees and fixes its own; HQ sees counts per academy only (POPIA).
 */
final class PhoneCheck
{
    /** type → [model, phone column, label] */
    private const TYPES = [
        'learner' => [Learner::class, 'phone', 'Learner'],
        'applicant' => [Application::class, 'phone', 'Applicant'],
        'mentor' => [Workplace::class, 'mentor_phone', 'Workplace mentor'],
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    /**
     * The current academy's numbers that need attention.
     *
     * @return list<array{type: string, id: string, label: string, name: string, phone: string, fix: string|null}>
     */
    public function items(): array
    {
        $out = [];
        foreach (self::TYPES as $type => [$class, $col, $label]) {
            $q = $class::query()->whereNotNull($col)->where($col, '!=', '');
            if ($class === Application::class) {
                $q->whereIn('status', ['new', 'contacted', 'waitlist']);
            }
            foreach ($q->get() as $m) {
                $phone = (string) $m->getAttribute($col);
                $norm = PhoneNumber::normalise($phone);
                if ($norm !== $phone) {
                    $out[] = ['type' => $type, 'id' => (string) $m->getKey(), 'label' => $label, 'name' => self::name($m), 'phone' => $phone, 'fix' => $norm];
                }
            }
        }

        return $out;
    }

    /** @return array{invalid: int, fixable: int} */
    public function counts(): array
    {
        $items = $this->items();
        $fixable = count(array_filter($items, fn ($i) => $i['fix'] !== null));

        return ['invalid' => count($items) - $fixable, 'fixable' => $fixable];
    }

    /**
     * HQ: counts for every academy (no names, no numbers).
     *
     * @return list<array{id: string, name: string, invalid: int, fixable: int}>
     */
    public function perAcademy(): array
    {
        $rows = [];
        foreach (Tenant::query()->orderBy('name')->get() as $t) {
            $c = $this->context->runAs($t, fn () => $this->counts());
            $rows[] = ['id' => $t->id, 'name' => $t->name] + $c;
        }

        return $rows;
    }

    /** Write every fixable number in its standard form. Returns how many changed. */
    public function fixFormats(User $actor): int
    {
        $n = 0;
        foreach ($this->items() as $i) {
            if ($i['fix'] !== null) {
                $this->save($i['type'], $i['id'], $i['fix'], $actor);
                $n++;
            }
        }

        return $n;
    }

    /** Correct one number (it must be a number we can reach). */
    public function correct(string $type, string $id, string $input, User $actor): string
    {
        $phone = PhoneNumber::normalise($input) ?? throw ValidationException::withMessages(['phone' => 'Enter a mobile number with its country code, for example +27 82 123 4567 or 082 123 4567.']);
        $this->save($type, $id, $phone, $actor);

        return $phone;
    }

    private function save(string $type, string $id, string $phone, User $actor): void
    {
        [$class, $col] = self::TYPES[$type] ?? throw ValidationException::withMessages(['type' => 'Unknown record.']);
        /** @var Model $m */
        $m = $class::query()->findOrFail($id);
        $m->setAttribute($col, $phone);
        $m->save();
        // The audit keeps the change, not the numbers.
        $this->audit->record('phone.corrected', $m, null, ['type' => $type], $actor);
    }

    private static function name(Model $m): string
    {
        return match (true) {
            $m instanceof Workplace => $m->mentor_name.' ('.$m->employer.')',
            default => trim((string) $m->getAttribute('first_names').' '.(string) $m->getAttribute('surname')),
        };
    }
}
