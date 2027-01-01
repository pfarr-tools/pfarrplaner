<?php

namespace App\Models\People;

use App\Traits\HasAttributeLabels;
use App\Traits\HasNameLabel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Persist a secret-free record of a Super-Admin two-factor recovery. */
class TwoFactorRecoveryAudit extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasNameLabel;

    /** Attributes accepted for creating an audit event. */
    protected $appends = ['label'];

    protected $fillable = [
        'actor_user_id',
        'target_user_id',
        'support_reference',
        'ip_address',
    ];

    /** @return BelongsTo<User, $this> The account that performed the recovery. */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return BelongsTo<User, $this> The account whose factor was recovered. */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
