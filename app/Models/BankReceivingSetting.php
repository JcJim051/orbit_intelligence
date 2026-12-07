<?php

namespace App\Models;

use Database\Factories\BankReceivingSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankReceivingSetting extends Model
{
    /** @use HasFactory<BankReceivingSettingFactory> */
    use HasFactory;

    protected $fillable = ['restriction_enabled', 'opens_at', 'closes_at', 'receiving_days', 'updated_by'];

    protected function casts(): array
    {
        return ['restriction_enabled' => 'boolean', 'receiving_days' => 'array'];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
