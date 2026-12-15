<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class EetSubmission extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id'];

    /** @var list<string> */
    private const IMMUTABLE = [
        'company_id',
        'document_id',
        'eic',
        'id_jednotky',
        'id_pokl',
        'porad_cis',
        'amount',
        'environment',
        'trigger',
        'eet_device_id',
    ];

    /** @var list<string> */
    private const ONCE = [
        'registered_attempt_id',
        'registered_certificate_id',
        'registered_cert_serial',
        'registered_cert_fingerprint_sha256',
        'registered_cert_valid_from',
        'registered_cert_valid_to',
        'registered_signed_at',
        'pok_code',
        'sent_at',
        'sale_at',
        'deadline_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (EetSubmission $submission): void {
            foreach (self::IMMUTABLE as $column) {
                if ($submission->isDirty($column)) {
                    throw new RuntimeException('Identita tržby je neměnná: '.$column);
                }
            }

            foreach (self::ONCE as $column) {
                if ($submission->isDirty($column) && $submission->getOriginal($column) !== null) {
                    throw new RuntimeException('Údaj tržby už byl zapsán: '.$column);
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'sale_at' => 'datetime',
            'deadline_at' => 'datetime',
            'triggered_at' => 'datetime',
            'registered_cert_valid_from' => 'datetime',
            'registered_cert_valid_to' => 'datetime',
            'registered_signed_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(EetAttempt::class);
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(EetCertificate::class, 'registered_certificate_id');
    }
}
