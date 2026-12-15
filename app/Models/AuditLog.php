<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

class AuditLog extends Model
{
    use BelongsToCompany, HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function record(string $event, ?Model $auditable = null, array $metadata = [], ?string $companyId = null, ?string $userId = null): void
    {
        $forbidden = ['password', 'certificate', 'certificate_encrypted', 'password_encrypted', 'iban', 'customer_email', 'two_factor_secret', 'dic'];
        $metadata = array_diff_key($metadata, array_flip($forbidden));

        static::query()->withoutGlobalScope('company')->create([
            'company_id' => $companyId ?? ($auditable?->getAttribute('company_id')),
            'user_id' => $userId ?? auth()->id(),
            'event' => $event,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getAttribute('id'),
            'metadata' => $metadata,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
            'created_at' => now(),
        ]);
    }
}
