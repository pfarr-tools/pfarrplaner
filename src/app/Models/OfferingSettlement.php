<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $
 */

namespace App\Models;

use App\Traits\HasAttributeLabels;
use App\Traits\HasNameLabel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Immutable finalized data set for one electronically signed offering.
 */
class OfferingSettlement extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasNameLabel;

    /** @var list<string> Attributes that may be written during finalization. */
    protected $appends = ['label'];

    protected $fillable = [
        'service_id',
        'revision',
        'snapshot',
        'signatures',
        'manifest',
        'status',
        'snapshot_hash',
        'manifest_hash',
        'pdf_path',
        'pdf_hash',
        'finalized_at',
    ];

    /** @var array<string, string> Database casts for structured settlement data. */
    protected $casts = [
        'snapshot' => 'array',
        'signatures' => 'array',
        'manifest' => 'array',
        'finalized_at' => 'datetime',
    ];

    /**
     * Return the service whose offering was finalized.
     *
     * @return BelongsTo<Service, $this> Related service.
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Liefert die unveränderlichen Dokumentartefakte der Opferurkunde.
     *
     * @return HasMany<DocumentArtifact, $this>
     */
    public function documentArtifacts(): HasMany
    {
        return $this->hasMany(DocumentArtifact::class, 'owner_id', 'id')
            ->where('owner_type', 'offering_settlement');
    }
}
