<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * U7-2b: a contracting company (employer) on a provider's SETA projects.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $registration_number
 * @property string|null $sdl_number
 * @property string|null $address
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property string|null $contact_email
 */
final class Company extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['name', 'registration_number', 'sdl_number', 'address', 'contact_name', 'contact_phone', 'contact_email'];
}
