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

namespace App\GraphQL\Support;

use GraphQL\Error\Error;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Validator\QueryValidationContext;
use GraphQL\Validator\Rules\ValidationRule;
use GraphQL\Validator\ValidationAborted;

/**
 * Begrenzt die Anzahl von Operationen (Batching) und Aliasen einer GraphQL-Anfrage.
 */
final class GraphqlLimitRule extends ValidationRule
{
    /**
     * Erzeugt die Regel mit den konfigurierten Obergrenzen.
     */
    public function __construct(
        private readonly int $maxAliases,
        private readonly int $maxOperations,
    ) {}

    /**
     * Meldet einen Fehler; ein bereits abgebrochener Validierungslauf wird beendet.
     */
    private function report(QueryValidationContext $context, Error $error): void
    {
        try {
            $context->reportError($error);
        } catch (ValidationAborted) {
            // Der Validierungslauf ist bereits abgebrochen; der Fehler bleibt gesammelt.
        }
    }

    /**
     * Liefert den Visitor für die Dokumentvalidierung.
     *
     * @return array<string, mixed>
     */
    public function getVisitor(QueryValidationContext $context): array
    {
        $aliases = 0;
        $reportedAlias = false;
        $reportedOperation = false;

        return [
            NodeKind::FIELD => function (FieldNode $field) use (&$aliases, &$reportedAlias, $context): void {
                if ($field->alias === null) {
                    return;
                }
                $aliases++;
                if ($aliases > $this->maxAliases && ! $reportedAlias) {
                    $reportedAlias = true;
                    $this->report($context, new Error(
                        'Die maximale Anzahl an Aliasen wurde überschritten.',
                        [$field],
                        null,
                        null,
                        null,
                        null,
                        ['code' => 'QUERY_LIMIT_EXCEEDED'],
                    ));
                }
            },
            NodeKind::DOCUMENT => [
                'leave' => function (DocumentNode $document) use (&$reportedOperation, $context): void {
                    if ($reportedOperation) {
                        return;
                    }
                    $operations = 0;
                    foreach ($document->definitions as $definition) {
                        if ($definition instanceof OperationDefinitionNode) {
                            $operations++;
                        }
                    }
                    if ($operations > $this->maxOperations) {
                        $reportedOperation = true;
                        $this->report($context, new Error(
                            'Die maximale Anzahl an Operationen wurde überschritten.',
                            null,
                            null,
                            null,
                            null,
                            null,
                            ['code' => 'QUERY_LIMIT_EXCEEDED'],
                        ));
                    }
                },
            ],
        ];
    }
}
