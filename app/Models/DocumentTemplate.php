<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DocumentTemplate extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_contact_payment' => 'boolean',
            'lines' => 'array',
        ];
    }
}
