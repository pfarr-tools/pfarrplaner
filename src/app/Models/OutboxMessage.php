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

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Persistierte Nachricht der Outbox für zuverlässige Seiteneffekte.
 *
 * @property int $id
 * @property string|null $deduplication_key
 * @property string $handler
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property int $max_attempts
 * @property Carbon|null $available_at
 * @property Carbon|null $locked_at
 * @property Carbon|null $sent_at
 * @property string|null $last_error
 */
class OutboxMessage extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /** @var list<string> */
    protected $fillable = [
        'deduplication_key',
        'handler',
        'payload',
        'status',
        'attempts',
        'max_attempts',
        'available_at',
        'locked_at',
        'sent_at',
        'last_error',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
        'max_attempts' => 'integer',
        'available_at' => 'datetime',
        'locked_at' => 'datetime',
        'sent_at' => 'datetime',
    ];
}
