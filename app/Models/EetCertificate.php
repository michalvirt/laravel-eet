<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EetCertificate extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id'];

    protected $hidden = [
        'certificate_encrypted',
        'password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'certificate_encrypted' => 'encrypted',
            'password_encrypted' => 'encrypted',
            'valid_from' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'material_purged_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isUsable(): bool
    {
        return $this->status === 'active'
            && $this->material_purged_at === null
            && $this->expires_at->isFuture()
            && $this->valid_from !== null
            && ! $this->valid_from->isFuture();
    }
}
