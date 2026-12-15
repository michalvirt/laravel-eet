<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MoneyS3Export extends Model
{
    use BelongsToCompany, HasUuids;

    public $timestamps = false;

    protected $table = 'money_s3_exports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'last_downloaded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
