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

namespace App\GraphQL\Contract;

use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Schema;
use GraphQL\Utils\BreakingChangesFinder;
use GraphQL\Utils\BuildSchema;
use GraphQL\Utils\SchemaPrinter;
use Throwable;

/**
 * Prüft GraphQL-SDL-Verträge auf kompatible Weiterentwicklung und stabile Hauptversionen.
 */
final class GraphqlContractChecker
{
    /**
     * Baut aus SDL ein Schema ohne Resolver.
     */
    public function schemaFromSdl(string $sdl): Schema
    {
        return BuildSchema::build($sdl, null, ['assumeValidSDL' => false]);
    }

    /**
     * Prüft eine neue SDL gegen die veröffentlichte Vertrags-SDL.
     *
     * @return list<string> Beschreibungen inkompatibler Änderungen; leer bedeutet kompatibel.
     */
    public function comparePublishedToCurrent(string $publishedSdl, string $currentSdl): array
    {
        $errors = [];
        try {
            $published = $this->schemaFromSdl($publishedSdl);
            $current = $this->schemaFromSdl($currentSdl);
        } catch (Throwable $exception) {
            return ['SDL konnte nicht geparst werden: '.$exception->getMessage()];
        }
        $this->assertNoWriteRoots($current, $errors);
        $this->assertDeprecationReasons($current, $errors);
        foreach (BreakingChangesFinder::findBreakingChanges($published, $current) as $change) {
            $errors[] = $change['type'].': '.$change['description'];
        }
        $this->assertNoRemovedFields($published, $current, $errors);

        return array_values(array_unique($errors));
    }

    /**
     * Prüft, ob das ausführbare Schema exakt der versionierten SDL entspricht.
     *
     * @return list<string> Abweichungen; leer bedeutet identisch.
     */
    public function compareRuntimeToSdl(Schema $runtime, string $sdl): array
    {
        $errors = [];
        $this->assertNoWriteRoots($runtime, $errors);
        try {
            $fromSdl = $this->schemaFromSdl($sdl);
        } catch (Throwable $exception) {
            return ['SDL konnte nicht geparst werden: '.$exception->getMessage()];
        }
        $options = [
            'sortArguments' => true,
            'sortEnumValues' => true,
            'sortFields' => true,
            'sortInputFields' => true,
            'sortTypes' => true,
        ];
        $runtimePrinted = SchemaPrinter::doPrint($runtime, $options);
        $sdlPrinted = SchemaPrinter::doPrint($fromSdl, $options);
        if ($runtimePrinted !== $sdlPrinted) {
            $errors[] = 'Das ausführbare Schema weicht von der versionierten SDL ab.';
        }

        return $errors;
    }

    /**
     * Erzwingt, dass Mutationen und Subscriptions nicht Teil des Vertrags sind.
     *
     * @param  list<string>  $errors  Gesammelte Fehler.
     */
    private function assertNoWriteRoots(Schema $schema, array &$errors): void
    {
        if ($schema->getMutationType() !== null) {
            $errors[] = 'Mutation-Wurzel ist in der Read-only-API unzulässig.';
        }
        if ($schema->getSubscriptionType() !== null) {
            $errors[] = 'Subscription-Wurzel ist in der Read-only-API unzulässig.';
        }
        $typeMap = $schema->getTypeMap();
        if (($typeMap['Mutation'] ?? null) instanceof ObjectType) {
            $errors[] = 'Mutation-Typ ist in der Read-only-API unzulässig.';
        }
        if (($typeMap['Subscription'] ?? null) instanceof ObjectType) {
            $errors[] = 'Subscription-Typ ist in der Read-only-API unzulässig.';
        }
        $queryType = $schema->getQueryType();
        if (! $queryType instanceof ObjectType) {
            $errors[] = 'Query-Wurzel fehlt.';
        }
    }

    /**
     * Verlangt bei Deprecations einen aussagekräftigen Ersatz-/Migrationshinweis.
     *
     * @param  list<string>  $errors  Gesammelte Fehler.
     */
    private function assertDeprecationReasons(Schema $schema, array &$errors): void
    {
        foreach ($schema->getTypeMap() as $type) {
            if ($type instanceof ObjectType || $type instanceof InterfaceType) {
                foreach ($type->getFields() as $field) {
                    if ($field->deprecationReason !== null && mb_strlen(trim($field->deprecationReason)) < 10) {
                        $errors[] = $type->name.'.'.$field->name.': Deprecation benötigt einen Ersatz-/Migrationshinweis.';
                    }
                }
            }
            if ($type instanceof EnumType) {
                foreach ($type->getValues() as $value) {
                    if ($value->deprecationReason !== null && mb_strlen(trim($value->deprecationReason)) < 10) {
                        $errors[] = $type->name.'.'.$value->name.': Deprecation benötigt einen Ersatz-/Migrationshinweis.';
                    }
                }
            }
            if ($type instanceof InputObjectType) {
                foreach ($type->getFields() as $field) {
                    if ($field->deprecationReason !== null && mb_strlen(trim($field->deprecationReason)) < 10) {
                        $errors[] = $type->name.'.'.$field->name.': Deprecation benötigt einen Ersatz-/Migrationshinweis.';
                    }
                }
            }
        }
    }

    /**
     * Stellt sicher, dass Felder nicht innerhalb derselben Hauptversion entfernt wurden.
     *
     * @param  list<string>  $errors  Gesammelte Fehler.
     */
    private function assertNoRemovedFields(Schema $old, Schema $new, array &$errors): void
    {
        $oldTypes = $old->getTypeMap();
        $newTypes = $new->getTypeMap();
        foreach ($oldTypes as $name => $oldType) {
            if (! isset($newTypes[$name])) {
                continue;
            }
            if ($oldType instanceof ObjectType && $newTypes[$name] instanceof ObjectType) {
                $oldFields = array_keys($oldType->getFields());
                $newFields = array_keys($newTypes[$name]->getFields());
                foreach (array_diff($oldFields, $newFields) as $removedField) {
                    $errors[] = $name.'.'.$removedField.': Feld wurde in Hauptversion 1 entfernt.';
                }
            }
        }
    }
}
