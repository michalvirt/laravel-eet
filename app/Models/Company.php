<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_vat_payer' => 'boolean',
            'vat_status_valid_from' => 'date',
            'archived_at' => 'datetime',
            'scope_acknowledged_at' => 'datetime',
            'money_settings' => 'array',
            'eet_enabled' => 'boolean',
            'ares_fetched_at' => 'datetime',
            'ares_record_updated_at' => 'date',
        ];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function users(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(EetDevice::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(EetCertificate::class);
    }

    public function membershipFor(User $user): ?CompanyUser
    {
        return CompanyUser::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $this->id)
            ->where('user_id', $user->id)
            ->first();
    }
}
