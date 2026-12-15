<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DocumentSeries extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'document_series';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'next_number' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
