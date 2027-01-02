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

namespace Tests\Architecture;

use App\GraphQL\Contract\GraphqlContractChecker;
use PHPUnit\Framework\TestCase;

/**
 * Schützt den veröffentlichten GraphQL-v1-Vertrag gegen unbeabsichtigte inkompatible Änderungen.
 */
final class GraphqlContractTest extends TestCase
{
    public function test_current_sdl_is_compatible_with_published_contract_baseline(): void
    {
        $current = $this->readFile(__DIR__.'/../../graphql/schema-v1.graphql');
        $published = $this->readFile(__DIR__.'/../../graphql/published/schema-v1.graphql');
        $checker = new GraphqlContractChecker;

        self::assertSame([], $checker->comparePublishedToCurrent($published, $current));
        self::assertSame([], $checker->comparePublishedToCurrent($current, $current));
        self::assertStringNotContainsString('type Mutation', $current);
        self::assertStringNotContainsString('type Subscription', $current);
        self::assertStringContainsString('query: Query', $current);
    }

    public function test_incompatible_changes_are_detected_while_compatible_additions_pass(): void
    {
        $checker = new GraphqlContractChecker;
        $old = $this->sdl('type Query { oldField(id: ID!): String, color: Color } enum Color { RED }');
        $breakingFieldRemoved = $this->sdl('type Query { color: Color } enum Color { RED }');
        self::assertNotSame([], $checker->comparePublishedToCurrent($old, $breakingFieldRemoved));

        $breakingTypeChanged = $this->sdl('type Query { oldField(id: ID!): Int, color: Color } enum Color { RED }');
        self::assertNotSame([], $checker->comparePublishedToCurrent($old, $breakingTypeChanged));

        $breakingRequiredArg = $this->sdl('type Query { oldField(id: ID!, extra: String!): String, color: Color } enum Color { RED }');
        self::assertNotSame([], $checker->comparePublishedToCurrent($old, $breakingRequiredArg));

        $breakingEnumRemoved = $this->sdl('type Query { oldField(id: ID!): String, color: Color } enum Color { BLUE }');
        self::assertNotSame([], $checker->comparePublishedToCurrent($old, $breakingEnumRemoved));

        $compatible = $this->sdl(
            'type Query { oldField(id: ID!, filter: String): String, color: Color, newField: String } enum Color { RED, GREEN }'
        );
        self::assertSame([], $checker->comparePublishedToCurrent($old, $compatible));

        $deprecated = $this->sdl(
            'type Query { oldField(id: ID!): String @deprecated(reason: "Ersetzt durch newField; bitte migrieren."), color: Color } enum Color { RED }'
        );
        self::assertSame([], $checker->comparePublishedToCurrent($old, $deprecated));

        $deprecatedWithoutReason = $this->sdl(
            'type Query { oldField(id: ID!): String @deprecated(reason: "kurz"), color: Color } enum Color { RED }'
        );
        self::assertNotSame([], $checker->comparePublishedToCurrent($old, $deprecatedWithoutReason));

        $withMutation = $this->sdl(
            'type Query { oldField(id: ID!): String, color: Color } type Mutation { write: String } enum Color { RED }'
        );
        self::assertNotSame([], $checker->comparePublishedToCurrent($old, $withMutation));
    }

    public function test_adr_defines_head_version_and_twelve_month_transition_policy(): void
    {
        $adr = $this->readFile(__DIR__.'/../../../docs/manual/technikhandbuch/adr/008-externe-graphql-api.md');
        self::assertStringContainsString('mindestens zwölf Monate', $adr);
        self::assertStringContainsString("neue\n  Hauptversion", $adr);
        self::assertStringContainsString('unabhängig von der Produktversion', $adr);
    }

    /**
     * Liest eine Vertragsdatei.
     */
    private function readFile(string $path): string
    {
        $content = file_get_contents($path);
        self::assertIsString($content, 'Datei nicht lesbar: '.$path);

        return $content;
    }

    /**
     * Ergänzt einen kleinen Testvertrag um Schema- und Skalarregeln.
     */
    private function sdl(string $body): string
    {
        return "schema { query: Query }\nscalar ID\nscalar String\nscalar Int\n".$body."\n";
    }
}
