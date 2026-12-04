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

namespace Tests\Unit\Configuration;

use App\Support\LoggingSafeLineFormatter;
use Illuminate\Support\Env;
use Tests\TestCase;

class LoggingConfigurationUnitTest extends TestCase
{
    public function test_stack_uses_stderr_by_default(): void
    {
        $channels = config('logging.channels.stack.channels');

        $this->assertSame(['stderr'], $channels);
    }

    public function test_stack_includes_sentry_logs_when_enabled(): void
    {
        Env::getRepository()->set('SENTRY_LOGS', 'true');

        try {
            /** @var array{channels: array{stack: array{channels: list<string>}}} $logging */
            $logging = require base_path('config/logging.php');

            $this->assertSame(
                ['stderr', 'sentry_logs'],
                $logging['channels']['stack']['channels']
            );
        } finally {
            Env::getRepository()->clear('SENTRY_LOGS');
        }
    }

    public function test_stack_includes_daily_logs_when_enabled(): void
    {
        Env::getRepository()->set('DAILY_LOGS', 'true');

        try {
            /** @var array{channels: array{stack: array{channels: list<string>}}} $logging */
            $logging = require base_path('config/logging.php');

            $this->assertSame(
                ['daily', 'stderr'],
                $logging['channels']['stack']['channels']
            );
        } finally {
            Env::getRepository()->clear('DAILY_LOGS');
        }
    }

    public function test_all_relevant_channels_use_the_safe_formatter(): void
    {
        /** @var array{channels: array<string, array<string, mixed>>} $logging */
        $logging = require base_path('config/logging.php');

        foreach (['single', 'daily', 'papertrail', 'stderr', 'syslog', 'csrf419'] as $channel) {
            $this->assertSame(LoggingSafeLineFormatter::class, $logging['channels'][$channel]['formatter']);
        }
    }

    /**
     * Prüft, dass Datei-Logs nur für Eigentümer und Gruppe beschreibbar sind.
     *
     * Weltweite Rechte würden Protokolle auch für andere Container-Benutzer
     * lesbar oder veränderbar machen.
     */
    public function test_file_log_channels_use_group_only_permissions(): void
    {
        /** @var array{channels: array<string, array<string, mixed>>} $logging */
        $logging = require base_path('config/logging.php');

        foreach (['daily', 'csrf419'] as $channel) {
            $this->assertSame(0660, $logging['channels'][$channel]['permission']);
        }
    }

    public function test_stderr_uses_the_safe_formatter_without_explicit_override(): void
    {
        Env::getRepository()->set('LOG_STDERR_FORMATTER', '');

        try {
            /** @var array{channels: array{stderr: array{formatter: string}}} $logging */
            $logging = require base_path('config/logging.php');

            $this->assertSame(LoggingSafeLineFormatter::class, $logging['channels']['stderr']['formatter']);
        } finally {
            Env::getRepository()->clear('LOG_STDERR_FORMATTER');
        }
    }
}
