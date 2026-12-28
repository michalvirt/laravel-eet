<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Identity\CompanyRole;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyUser extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'company_user';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['role' => CompanyRole::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
