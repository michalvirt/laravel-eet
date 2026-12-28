<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Accounting\ExportFormat;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AccountingExport extends Model
{
    use BelongsToCompany, HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'format' => ExportFormat::class,
            'period_from' => 'date',
            'period_to' => 'date',
            'last_downloaded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'accounting_export_documents');
    }
}
