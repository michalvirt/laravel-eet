<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use RuntimeException;

class Document extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id'];

    /** @var list<string> */
    private const MUTABLE = [
        'payment_status',
        'paid_at',
        'qr_first_presented_at',
        'qr_first_presented_by',
        'qr_first_presented_channel',
        'qr_presented_count',
        'qr_last_presented_at',
        'pdf_path',
        'pdf_first_hash',
        'exported_at',
        'money_s3_export_id',
        'customer_email',
        'updated_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (Document $document): void {
            foreach (array_keys($document->getDirty()) as $column) {
                if (! in_array($column, self::MUTABLE, true)) {
                    throw new RuntimeException('Doklad je po vystavení neměnný: '.$column);
                }
            }

            if ($document->isDirty('pdf_first_hash') && $document->getOriginal('pdf_first_hash') !== null) {
                throw new RuntimeException('Otisk prvního PDF se nepřepisuje.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_contact_payment' => 'boolean',
            'paid_at' => 'datetime',
            'amount_due' => 'decimal:2',
            'total_without_vat' => 'decimal:2',
            'total_vat' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'qr_first_presented_at' => 'datetime',
            'qr_last_presented_at' => 'datetime',
            'render_data' => 'array',
            'supplier_snapshot' => 'array',
            'issued_at' => 'datetime',
            'duzp' => 'date',
            'is_late_entry' => 'boolean',
            'exported_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(DocumentItem::class)->orderBy('position');
    }

    public function submission(): HasOne
    {
        return $this->hasOne(EetSubmission::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function eetDevice(): BelongsTo
    {
        return $this->belongsTo(EetDevice::class, 'eet_device_id');
    }
}
