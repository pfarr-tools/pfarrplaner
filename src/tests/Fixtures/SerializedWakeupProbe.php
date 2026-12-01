<?php

namespace Tests\Fixtures;

/** Record whether unsafe PHP deserialization invoked object magic. */
final class SerializedWakeupProbe
{
    public static bool $wakeupExecuted = false;

    /** Mark object construction during PHP deserialization. */
    public function __wakeup(): void
    {
        self::$wakeupExecuted = true;
    }
}
