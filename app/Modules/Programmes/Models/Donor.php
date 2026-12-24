<?php

namespace App\Modules\Programmes\Models;

use App\Modules\Core\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Organisation-wide master data: visible to everyone with projects.view (doc 07 §4). */
class Donor extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $casts = ['is_active' => 'boolean'];

    public function grants(): HasMany
    {
        return $this->hasMany(Grant::class);
    }
}
