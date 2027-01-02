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

namespace App\GraphQL;

use App\GraphQL\Auth\GraphqlRequestContext;
use App\GraphQL\Resolvers\GraphqlResolverRegistry;
use App\GraphQL\Support\ByteCountScalar;
use App\GraphQL\Support\DateScalar;
use App\GraphQL\Support\DateTimeScalar;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\BuildSchema;
use LogicException;
use RuntimeException;

/**
 * Baut das veröffentlichte GraphQL-v1-Schema ausschließlich aus der versionierten SDL.
 *
 * Es werden keine Eloquent-Modelle, Relationen oder CRUD-Resolver automatisch
 * eingebunden. Jedes Feld muss einen expliziten Resolver besitzen.
 */
final class GraphqlSchemaFactory
{
    /**
     * Erzeugt die Schemafabrik mit den expliziten Feldresolvern.
     */
    public function __construct(private readonly GraphqlResolverRegistry $resolvers) {}

    /**
     * Liest die versionierte SDL-Datei und erzeugt das ausführbare Schema.
     */
    public function build(): Schema
    {
        $path = config('graphql.schema_path', base_path('graphql/schema-v1.graphql'));
        if (! is_string($path) || ! is_file($path)) {
            throw new RuntimeException('GraphQL-Schema-SDL fehlt.');
        }
        $sdl = file_get_contents($path);
        if (! is_string($sdl) || trim($sdl) === '') {
            throw new RuntimeException('GraphQL-Schema-SDL konnte nicht gelesen werden.');
        }
        $schema = BuildSchema::build(
            $sdl,
            null,
            ['assumeValidSDL' => false],
            null,
            [new DateTimeScalar, new DateScalar, new ByteCountScalar],
        );
        $resolvers = $this->resolvers->resolvers();
        foreach ($schema->getTypeMap() as $type) {
            if (! $type instanceof ObjectType || str_starts_with($type->name, '__')) {
                continue;
            }
            foreach ($type->getFields() as $field) {
                $key = $type->name.'.'.$field->name;
                $resolver = $resolvers[$key] ?? null;
                if ($resolver === null) {
                    throw new LogicException('Kein expliziter Resolver für GraphQL-Feld '.$key.'.');
                }
                $field->resolveFn = static function (
                    mixed $source,
                    array $args,
                    mixed $context,
                ) use ($resolver): mixed {
                    if ($context instanceof GraphqlRequestContext) {
                        $context->guard->check();
                    }

                    return $resolver($source, $args, $context);
                };
                $complexity = $this->complexityFor($key);
                if ($complexity !== null) {
                    $field->complexityFn = $complexity;
                }
            }
        }

        return $schema;
    }

    /**
     * Liefert die Komplexitätsfunktion für listenförmige Wurzelfelder.
     */
    private function complexityFor(string $key): ?callable
    {
        if (! in_array($key, [
            'Query.calendarEntries',
            'Query.services',
            'Query.places',
            'Query.organizations',
        ], true)) {
            return null;
        }
        $maxValue = config('graphql.limits.max_page_size', 100);
        $maxPage = is_numeric($maxValue) ? max(1, (int) $maxValue) : 100;

        return static function (int $childrenComplexity, array $args) use ($maxPage): int {
            $first = $args['first'] ?? 50;
            $size = is_int($first) ? max(1, min($maxPage, $first)) : 50;

            return ($childrenComplexity + 1) * $size + 1;
        };
    }

    /**
     * Prüft die Struktur des Schemas ohne HTTP-Ausführung.
     */
    public function assertValidContract(): void
    {
        $schema = $this->build();
        if ($schema->getMutationType() !== null || $schema->getSubscriptionType() !== null) {
            throw new LogicException('Die externe GraphQL-API darf keine Mutation- oder Subscription-Wurzel enthalten.');
        }
        $queryType = $schema->getQueryType();
        if (! $queryType instanceof Type) {
            throw new LogicException('Die externe GraphQL-API benötigt eine Query-Wurzel.');
        }
    }
}
