<?php

namespace Tests\Unit;

use App\Liturgy\Music\ABCMusic;
use App\Models\Liturgy\Song;
use ReflectionMethod;
use Tests\TestCase;

/** Ensure song metadata cannot become shell syntax through ABC cache paths. */
final class ABCMusicUnitTest extends TestCase
{
    /** Cache paths use opaque names even when stored song metadata contains metacharacters. */
    public function test_cache_paths_do_not_include_untrusted_song_metadata(): void
    {
        $song = (new Song)->forceFill([
            'songbook_abbreviation' => '../../outside; touch /tmp/pfarrplaner-injected',
            'reference' => '1;$(id)',
        ]);
        $song->setRelation('verses', collect());

        $cachePath = $this->cachedFilePath($song, false);
        $wildcardPath = $this->cachedFilePath($song, true);

        self::assertSame(storage_path('app/music/abc'), dirname($cachePath));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}--[a-f0-9]{32}\.jpg$/', basename($cachePath));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}--\*\.jpg$/', basename($wildcardPath));
        self::assertStringNotContainsString('outside', $cachePath);
        self::assertStringNotContainsString('touch', $cachePath);
    }

    /** Invoke the protected path builder without accessing a database record. */
    private function cachedFilePath(Song $song, bool $wildcard): string
    {
        $method = new ReflectionMethod(ABCMusic::class, 'cachedFilePath');

        $path = $method->invoke(null, $song, '', 'music', ABCMusic::COLORS_NORMAL, null, $wildcard);
        self::assertIsString($path);

        return $path;
    }
}
