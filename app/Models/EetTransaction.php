<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * One row per message sent to the tax administrator, with both XML documents.
 * It is written before sending, completed once and never changed again.
 */
class EetTransaction extends Model
{
    use BelongsToCompany, HasUuids;

    public const PENDING = 'pending';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (EetTransaction $transaction): void {
            if ($transaction->getOriginal('result') !== self::PENDING) {
                throw new RuntimeException('Dokončený záznam komunikace s EET je neměnný.');
            }
        });

        static::deleting(function (): void {
            throw new RuntimeException('Záznam komunikace s EET nelze smazat.');
        });
    }

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'responded_at' => 'datetime',
            'server_time' => 'datetime',
            'verification' => 'boolean',
            'first_send' => 'boolean',
            'signature_verified' => 'boolean',
            'test_flag' => 'boolean',
            'warnings' => 'array',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
