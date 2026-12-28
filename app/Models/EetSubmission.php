<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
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
        'registered_transaction_id',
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

    /**
     * Sales that still have to reach EET.
     */
    public function scopeInQueue(Builder $query): void
    {
        $query->whereIn('status', ['pending_retry', 'failed', 'sending']);
    }

    /**
     * Queued sales that nothing is sending right now.
     */
    public function scopeSendable(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->whereIn('status', ['pending_retry', 'failed'])
                ->orWhere(function (Builder $query): void {
                    $query->where('status', 'sending')->where('updated_at', '<', now()->subMinute());
                });
        });
    }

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
            'first_attempt_at' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(EetTransaction::class);
    }

    /**
     * Sent, or still waiting, after the 48 hour limit.
     */
    public function isLate(): bool
    {
        return $this->deadline_at !== null
            && ! in_array($this->status, ['not_applicable', 'voided', 'awaiting_trigger'], true)
            && ($this->sent_at ?? now())->greaterThan($this->deadline_at);
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(EetCertificate::class, 'registered_certificate_id');
    }
}
