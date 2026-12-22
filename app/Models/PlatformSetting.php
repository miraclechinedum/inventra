<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One platform setting. Read and written only through App\Platform\PlatformSettings and the
 * UpdatePlatformSettings action, never from a request directly.
 */
class PlatformSetting extends Model
{
    protected $guarded = ['*'];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'updated_by');
    }

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
