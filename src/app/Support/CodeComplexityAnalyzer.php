<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Support;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

/** Measures soft maintainability indicators for PHP source code. */
final class CodeComplexityAnalyzer
{
    /**
     * Parse PHP source and report declarations with their structural metrics.
     *
     * @param  string  $source  PHP source to measure.
     * @return list<array{type: string, name: string, lineCount: int, parameterCount?: int, nesting?: int, cyclomaticComplexity?: int}> Declaration metrics.
     *
     * @throws Error When the source cannot be parsed.
     */
    public function analyze(string $source): array
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $nodes = $parser->parse($source) ?? [];
        $metrics = [];

        $traverser = new NodeTraverser;
        $traverser->addVisitor(new class($metrics) extends NodeVisitorAbstract
        {
            /** @var list<array{type: string, name: string, lineCount: int, parameterCount?: int, nesting?: int, cyclomaticComplexity?: int}> */
            private array $metrics;

            /**
             * Keep the caller's metrics list as the visitor output buffer.
             *
             * @param  list<array{type: string, name: string, lineCount: int, parameterCount?: int, nesting?: int, cyclomaticComplexity?: int}>  $metrics  Metrics collected during traversal.
             */
            public function __construct(array &$metrics)
            {
                $this->metrics = &$metrics;
            }

            /**
             * Record class and function metrics for the current AST node.
             *
             * @param  Node  $node  Node visited by the parser traversal.
             * @return null Traversal is never stopped by this visitor.
             */
            public function enterNode(Node $node): ?int
            {
                if ($node instanceof ClassLike) {
                    $this->metrics[] = [
                        'type' => 'class',
                        'name' => $node->name?->toString() ?? '{anonymous}',
                        'lineCount' => $node->getEndLine() - $node->getStartLine() + 1,
                    ];
                }

                if (! $node instanceof FunctionLike) {
                    return null;
                }

                [$nesting, $complexity] = $this->measureFunction($node);
                $this->metrics[] = [
                    'type' => 'function',
                    'name' => $this->functionName($node),
                    'lineCount' => $node->getEndLine() - $node->getStartLine() + 1,
                    'parameterCount' => count($node->getParams()),
                    'nesting' => $nesting,
                    'cyclomaticComplexity' => $complexity,
                ];

                return null;
            }

            /**
             * Measure branching and nested control structures in a declaration body.
             *
             * @param  FunctionLike  $function  Function or method being measured.
             * @return array{int, int} Maximum nesting and cyclomatic complexity.
             */
            private function measureFunction(FunctionLike $function): array
            {
                $maximumNesting = 0;
                $complexity = 1;

                /**
                 * Walk a declaration body while tracking nesting and decision points.
                 *
                 * @param  Node  $node  Current statement or expression.
                 * @param  int  $depth  Number of enclosing control-flow scopes.
                 */
                $walk = function (Node $node, int $depth) use (&$walk, &$maximumNesting, &$complexity, $function): void {
                    if ($node !== $function && $node instanceof FunctionLike) {
                        return;
                    }

                    if ($this->isComplexityBranch($node)) {
                        $complexity++;
                    }

                    if ($this->isNestingContainer($node)) {
                        $depth++;
                        $maximumNesting = max($maximumNesting, $depth);
                    }

                    foreach ($node->getSubNodeNames() as $subNodeName) {
                        $subNode = $node->{$subNodeName};
                        if ($subNode instanceof Node) {
                            $walk($subNode, $depth);
                        } elseif (is_array($subNode)) {
                            foreach ($subNode as $child) {
                                if ($child instanceof Node) {
                                    $walk($child, $depth);
                                }
                            }
                        }
                    }
                };

                if ($function instanceof ArrowFunction) {
                    $walk($function->expr, 0);
                } else {
                    foreach ($function->getStmts() ?? [] as $statement) {
                        $walk($statement, 0);
                    }
                }

                return [$maximumNesting, $complexity];
            }

            /** Determine whether a node adds a cyclomatic decision point. */
            private function isComplexityBranch(Node $node): bool
            {
                return $node instanceof Node\Stmt\If_
                    || $node instanceof Node\Stmt\ElseIf_
                    || $node instanceof Node\Stmt\For_
                    || $node instanceof Node\Stmt\Foreach_
                    || $node instanceof Node\Stmt\While_
                    || $node instanceof Node\Stmt\Do_
                    || $node instanceof Node\Stmt\Catch_
                    || $node instanceof Node\Stmt\Case_
                    || $node instanceof Node\Expr\Ternary
                    || $node instanceof Node\Expr\BinaryOp\BooleanAnd
                    || $node instanceof Node\Expr\BinaryOp\BooleanOr
                    || $node instanceof Node\Expr\BinaryOp\LogicalAnd
                    || $node instanceof Node\Expr\BinaryOp\LogicalOr
                    || $node instanceof Node\Expr\BinaryOp\LogicalXor
                    || $node instanceof Node\Expr\BinaryOp\Coalesce
                    || $node instanceof Node\MatchArm;
            }

            /** Determine whether a node introduces a nested control-flow scope. */
            private function isNestingContainer(Node $node): bool
            {
                return $node instanceof Node\Stmt\If_
                    || $node instanceof Node\Stmt\For_
                    || $node instanceof Node\Stmt\Foreach_
                    || $node instanceof Node\Stmt\While_
                    || $node instanceof Node\Stmt\Do_
                    || $node instanceof Node\Stmt\Switch_
                    || $node instanceof Node\Stmt\TryCatch;
            }

            /** Return a readable declaration name for the report. */
            private function functionName(FunctionLike $function): string
            {
                if ($function instanceof ClassMethod) {
                    return $function->name->toString();
                }

                if ($function instanceof Function_) {
                    return $function->name->toString();
                }

                return '{closure}';
            }
        });

        $traverser->traverse($nodes);

        return $metrics;
    }
}
