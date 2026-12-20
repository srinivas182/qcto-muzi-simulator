<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The seller and payment details printed on every invoice (one row, edited by Super Admin).
 *
 * @property string $id
 * @property string|null $seller_name
 * @property string|null $registration_number
 * @property string|null $vat_number
 * @property array<string, string|null> $address
 * @property string|null $email
 * @property string|null $phone
 * @property array<string, string|null> $bank
 * @property string $vat_rate
 * @property string $invoice_prefix
 * @property string $credit_note_prefix
 * @property int $due_days
 * @property string|null $updated_by
 * @property int|null $centre_year_cents CP-2: centre plan per year
 * @property int|null $centre_month_cents CP-2: monthly plan per centre per month
 * @property array<string, array{size: int, cents: int}> $bundle_prices CP-2
 * @property bool $public_signup CP-2
 * @property int $trial_days CP-5: 0 = no free trial
 * @property int $trial_programmes CP-5
 * @property bool $signup_approval CP-5: public sign-ups wait for HQ
 * @property bool $signup_validate_numbers OB-1: check registration and accreditation number formats at sign-up
 * @property int|null $a2e_centre_cents U7-6: per training centre per month
 * @property int|null $a2e_learner_cents U7-6: per active learner per month
 * @property int|null $addon_home_affairs_cents
 * @property int|null $addon_sms_cents
 * @property int|null $addon_whatsapp_cents
 */
class BillingSetting extends Model
{
    use HasUuids;

    protected $fillable = ['seller_name', 'registration_number', 'vat_number', 'address', 'email', 'phone', 'bank', 'vat_rate', 'invoice_prefix', 'credit_note_prefix', 'due_days', 'updated_by', 'a2e_centre_cents', 'a2e_learner_cents', 'addon_home_affairs_cents', 'addon_sms_cents', 'addon_whatsapp_cents', 'centre_year_cents', 'centre_month_cents', 'bundle_prices', 'public_signup', 'trial_days', 'trial_programmes', 'signup_approval', 'signup_validate_numbers'];

    protected $attributes = ['key' => 'default', 'address' => '{}', 'bank' => '{}', 'vat_rate' => 15, 'invoice_prefix' => 'INV-', 'credit_note_prefix' => 'CN-', 'due_days' => 7];

    protected function casts(): array
    {
        return ['address' => 'array', 'bank' => 'array', 'due_days' => 'integer', 'a2e_centre_cents' => 'integer', 'a2e_learner_cents' => 'integer', 'addon_home_affairs_cents' => 'integer', 'addon_sms_cents' => 'integer', 'addon_whatsapp_cents' => 'integer', 'centre_year_cents' => 'integer', 'centre_month_cents' => 'integer', 'bundle_prices' => 'array', 'public_signup' => 'boolean', 'trial_days' => 'integer', 'trial_programmes' => 'integer', 'signup_approval' => 'boolean', 'signup_validate_numbers' => 'boolean'];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate(['key' => 'default'], ['vat_rate' => config('billing.vat_rate')]);
    }

    public function vatRate(): float
    {
        return (float) $this->vat_rate;
    }
}
