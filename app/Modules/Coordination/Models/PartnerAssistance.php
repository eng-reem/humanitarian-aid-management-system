<?php

namespace App\Modules\Coordination\Models;

use App\Modules\Beneficiaries\Models\Household;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerAssistance extends Model
{
    protected $table = 'partner_assistance';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['assisted_on' => 'date'];

    public const TYPES = ['food', 'hygiene', 'cash', 'other'];

    public function import(): BelongsTo
    {
        return $this->belongsTo(PartnerImport::class, 'import_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
