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

use App\Models\People\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Unveränderliches, gespeichertes Dokumentartefakt mit Prüfsumme und Metadatensnapshot.
 *
 * @property int $id
 * @property string $uuid
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property string $kind
 * @property string $mime_type
 * @property string $path
 * @property string $checksum
 * @property int $size
 * @property array<string, mixed>|null $snapshot
 * @property int|null $created_by
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class DocumentArtifact extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'owner_type',
        'owner_id',
        'kind',
        'mime_type',
        'path',
        'checksum',
        'size',
        'snapshot',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'size' => 'integer',
        'snapshot' => 'array',
    ];

    /**
     * Verhindert nachträgliche Änderungen an gespeicherten Artefakten.
     */
    protected static function booted(): void
    {
        static::updating([self::class, 'rejectUpdate']);
        static::deleting([self::class, 'rejectDelete']);
    }

    /**
     * Verwendet die UUID als Routenschlüssel für geschützte Downloads.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Liefert die Person, die das Artefakt erzeugt hat.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Wirft bei jedem Aktualisierungsversuch eine fachliche Ausnahme.
     */
    public static function rejectUpdate(): never
    {
        throw new LogicException('Dokumentartefakte sind unveränderlich und dürfen nicht aktualisiert werden.');
    }

    /**
     * Wirft bei jedem Löschversuch über das Modell eine fachliche Ausnahme.
     */
    public static function rejectDelete(): never
    {
        throw new LogicException('Dokumentartefakte werden nur über die Aufbewahrungsbereinigung entfernt.');
    }
}
