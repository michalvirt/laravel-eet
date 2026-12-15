<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EetDevice extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(EetUnit::class, 'eet_unit_id');
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(EetCertificate::class, 'eet_certificate_id');
    }

    public function series(): HasMany
    {
        return $this->hasMany(DocumentSeries::class);
    }
}
