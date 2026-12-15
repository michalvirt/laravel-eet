<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class EetAttempt extends Model
{
    use BelongsToCompany, HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cert_valid_from' => 'datetime',
            'cert_valid_to' => 'datetime',
            'signed_at' => 'datetime',
            'started_at' => 'datetime',
            'first_send' => 'boolean',
            'warnings' => 'array',
        ];
    }
}
