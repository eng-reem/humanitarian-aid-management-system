<?php

namespace App\Modules\Coordination\Models;

use App\Models\User;
use App\Modules\Core\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerImport extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    public function rowsList(): HasMany
    {
        return $this->hasMany(PartnerAssistance::class, 'import_id');
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
