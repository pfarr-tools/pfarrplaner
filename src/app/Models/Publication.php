<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Models;

use App\Publications\PublicationStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Persistierte Veröffentlichung eines fachlichen Inhalts an einen Delivery-Kanal.
 *
 * @property int $id
 * @property string $uuid
 * @property string $source_type
 * @property string $source_id
 * @property string $channel
 * @property PublicationStatus $status
 * @property array<string, mixed> $payload
 * @property string|null $deduplication_key
 * @property string|null $external_id
 * @property string|null $last_error
 * @property int|null $published_by
 * @property CarbonInterface|null $published_at
 * @property CarbonInterface|null $withdrawn_at
 */
class Publication extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'source_type',
        'source_id',
        'channel',
        'status',
        'payload',
        'deduplication_key',
        'external_id',
        'last_error',
        'published_by',
        'published_at',
        'withdrawn_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => PublicationStatus::class,
        'payload' => 'array',
        'published_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    /**
     * Ergänzt eine stabile UUID beim Anlegen.
     */
    protected static function booted(): void
    {
        static::creating(function (Publication $publication): void {
            if (! is_string($publication->uuid) || $publication->uuid === '') {
                $publication->uuid = (string) Str::uuid();
            }
        });
    }
}
