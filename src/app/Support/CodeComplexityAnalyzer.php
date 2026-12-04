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
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

/** Measures soft maintainability indicators for PHP source code. */
final class CodeComplexityAnalyzer
{
    /**
     * Parse PHP source and report declarations with their structural metrics.
     *
     * NPath counts possible execution paths: sequences multiply, alternatives add and each loop contributes
     * an additional path without an iteration. Counts are saturated at MAX_NPATH. Import counts are file-scoped
     * in PHP and therefore reported for every class declared in the same source.
     *
     * @param  string  $source  PHP source to measure.
     * @return list<array{type: string, name: string, lineCount: int, parameterCount?: int, nesting?: int, cyclomaticComplexity?: int, npathComplexity?: int, publicMethodCount?: int, importCount?: int}> Declaration metrics.
     *
     * @throws Error When the source cannot be parsed.
     */
    public function analyze(string $source): array
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $nodes = $parser->parse($source) ?? [];
        $importCount = $this->countImports($nodes);
        $metrics = [];

        $traverser = new NodeTraverser;
        $traverser->addVisitor(new class($metrics, $importCount) extends NodeVisitorAbstract
        {
            /** Saturation limit for path counts, so deeply nested branches cannot overflow or produce unusable numbers. */
            private const MAX_NPATH = 1_000_000;

            /** @var list<array{type: string, name: string, lineCount: int, parameterCount?: int, nesting?: int, cyclomaticComplexity?: int, npathComplexity?: int, publicMethodCount?: int, importCount?: int}> */
            private array $metrics;

            /** Number of class imports declared in the current source file. */
            private int $importCount;

            /**
             * Keep the caller's metrics list as the visitor output buffer.
             *
             * @param  list<array{type: string, name: string, lineCount: int, parameterCount?: int, nesting?: int, cyclomaticComplexity?: int, npathComplexity?: int, publicMethodCount?: int, importCount?: int}>  $metrics  Metrics collected during traversal.
             * @param  int  $importCount  Number of class imports in the parsed source.
             */
            public function __construct(array &$metrics, int $importCount)
            {
                $this->metrics = &$metrics;
                $this->importCount = $importCount;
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
                        'publicMethodCount' => $this->countPublicMethods($node),
                        'importCount' => $this->importCount,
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
                    'npathComplexity' => $this->measureNPath($node),
                ];

                return null;
            }

            /**
             * Count public methods declared directly in a class-like declaration.
             *
             * Nested classes and inherited methods are not part of this count.
             *
             * @param  ClassLike  $class  Class, interface, trait or enum to inspect.
             * @return int Number of directly declared public methods.
             */
            private function countPublicMethods(ClassLike $class): int
            {
                $count = 0;
                foreach ($class->stmts ?? [] as $statement) {
                    if ($statement instanceof ClassMethod && $statement->isPublic()) {
                        $count++;
                    }
                }

                return $count;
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

            /**
             * Measure the number of possible execution paths through a declaration.
             *
             * @param  FunctionLike  $function  Function or method being measured.
             * @return int Saturated number of possible execution paths.
             */
            private function measureNPath(FunctionLike $function): int
            {
                if ($function instanceof ArrowFunction) {
                    return $this->nPath($function->expr);
                }

                return $this->nPathStatements($function->getStmts());
            }

            /**
             * Combine the path counts of statements executed one after another.
             *
             * @param  Node[]|null  $statements  Statements forming a linear execution sequence.
             * @return int Saturated product of the statement path counts.
             */
            private function nPathStatements(?array $statements): int
            {
                $paths = 1;
                foreach ($statements ?? [] as $statement) {
                    $paths = $this->saturatedMultiply($paths, $this->nPath($statement));
                }

                return $paths;
            }

            /**
             * Calculate the saturated path count of one AST node.
             *
             * Alternatives (if, switch, match, catch, short-circuit operators) add their branch counts,
             * loops add a path for zero iterations, and all other subnodes multiply in sequence.
             * Nested function declarations are not part of the enclosing declaration's path count.
             *
             * @param  Node  $node  Current statement or expression.
             * @return int Saturated path count for this node.
             */
            private function nPath(Node $node): int
            {
                if ($node instanceof FunctionLike) {
                    return 1;
                }

                if ($node instanceof Node\Stmt\If_) {
                    $paths = $this->nPath($node->cond);
                    $paths = $this->saturatedAdd($paths, $this->nPathStatements($node->stmts));
                    foreach ($node->elseifs as $elseif) {
                        $alternative = $this->saturatedAdd(
                            $this->nPath($elseif->cond),
                            $this->nPathStatements($elseif->stmts),
                        );
                        $paths = $this->saturatedAdd($paths, $alternative);
                    }
                    $paths = $this->saturatedAdd(
                        $paths,
                        $node->else === null ? 1 : $this->nPathStatements($node->else->stmts),
                    );

                    return $paths;
                }

                if ($node instanceof Node\Stmt\For_) {
                    $conditionPaths = 1;
                    foreach ($node->cond as $condition) {
                        $conditionPaths = $this->saturatedAdd($conditionPaths, $this->nPath($condition));
                    }

                    return $this->loopPaths($conditionPaths, $node->stmts);
                }

                if ($node instanceof Node\Stmt\Foreach_) {
                    return $this->loopPaths($this->nPath($node->expr), $node->stmts);
                }

                if ($node instanceof Node\Stmt\While_ || $node instanceof Node\Stmt\Do_) {
                    return $this->loopPaths($this->nPath($node->cond), $node->stmts);
                }

                if ($node instanceof Node\Stmt\Switch_) {
                    $paths = $this->nPath($node->cond);
                    $hasDefault = false;
                    foreach ($node->cases as $case) {
                        if ($case->cond === null) {
                            $hasDefault = true;
                        }
                        $paths = $this->saturatedAdd($paths, $this->nPathStatements($case->stmts));
                    }

                    return $hasDefault ? $paths : $this->saturatedAdd($paths, 1);
                }

                if ($node instanceof Node\Stmt\TryCatch) {
                    $paths = $this->nPathStatements($node->stmts);
                    foreach ($node->catches as $catch) {
                        $paths = $this->saturatedAdd($paths, $this->nPathStatements($catch->stmts));
                    }
                    if ($node->finally !== null) {
                        $paths = $this->saturatedMultiply($paths, $this->nPathStatements($node->finally->stmts));
                    }

                    return $paths;
                }

                if ($node instanceof Node\Expr\Ternary) {
                    $paths = $this->saturatedAdd($this->nPath($node->cond), $this->nPath($node->if ?? $node->cond));

                    return $this->saturatedAdd($paths, $this->nPath($node->else));
                }

                if ($node instanceof Node\Expr\Match_) {
                    $paths = $this->nPath($node->cond);
                    $hasDefault = false;
                    foreach ($node->arms as $arm) {
                        if ($arm->conds === null) {
                            $hasDefault = true;
                        }
                        $paths = $this->saturatedAdd($paths, $this->nPath($arm->body));
                    }

                    return $hasDefault ? $paths : $this->saturatedAdd($paths, 1);
                }

                if ($node instanceof Node\Expr\BinaryOp\BooleanAnd
                    || $node instanceof Node\Expr\BinaryOp\BooleanOr
                    || $node instanceof Node\Expr\BinaryOp\LogicalAnd
                    || $node instanceof Node\Expr\BinaryOp\LogicalOr
                    || $node instanceof Node\Expr\BinaryOp\LogicalXor
                    || $node instanceof Node\Expr\BinaryOp\Coalesce
                ) {
                    return $this->saturatedAdd($this->nPath($node->left), $this->nPath($node->right));
                }

                $paths = 1;
                foreach ($node->getSubNodeNames() as $subNodeName) {
                    $subNode = $node->{$subNodeName};
                    if ($subNode instanceof Node) {
                        $paths = $this->saturatedMultiply($paths, $this->nPath($subNode));
                    } elseif (is_array($subNode)) {
                        foreach ($subNode as $child) {
                            if ($child instanceof Node) {
                                $paths = $this->saturatedMultiply($paths, $this->nPath($child));
                            }
                        }
                    }
                }

                return $paths;
            }

            /**
             * Add condition, body and zero-iteration paths of a loop.
             *
             * @param  int  $conditionPaths  Path count of the loop condition or iterated expression.
             * @param  Node[]|null  $statements  Statements in the loop body.
             * @return int Saturated path count of the loop.
             */
            private function loopPaths(int $conditionPaths, ?array $statements): int
            {
                $paths = $this->saturatedAdd($conditionPaths, $this->nPathStatements($statements));

                return $this->saturatedAdd($paths, 1);
            }

            /**
             * Add two path counts without exceeding the saturation limit.
             *
             * @param  int  $first  First path count.
             * @param  int  $second  Second path count.
             * @return int Sum or saturation limit.
             */
            private function saturatedAdd(int $first, int $second): int
            {
                if ($first > self::MAX_NPATH - $second) {
                    return self::MAX_NPATH;
                }

                return $first + $second;
            }

            /**
             * Multiply two path counts without exceeding the saturation limit.
             *
             * @param  int  $first  First path count.
             * @param  int  $second  Second path count.
             * @return int Product or saturation limit.
             */
            private function saturatedMultiply(int $first, int $second): int
            {
                if ($second > 0 && $first > intdiv(self::MAX_NPATH, $second)) {
                    return self::MAX_NPATH;
                }

                return $first * $second;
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

    /**
     * Count class imports in the parsed source, including grouped imports and ignoring function and constant imports.
     * Grouped imports without an explicit type are class imports in PHP and are counted accordingly.
     *
     * @param  Node[]  $nodes  Top-level statements of the parsed source.
     * @return int Number of imported classes.
     */
    private function countImports(array $nodes): int
    {
        $finder = new NodeFinder;
        $count = 0;
        foreach ($finder->findInstanceOf($nodes, Use_::class) as $use) {
            if ($use->type === Use_::TYPE_NORMAL) {
                $count += count($use->uses);
            }
        }
        foreach ($finder->findInstanceOf($nodes, GroupUse::class) as $groupUse) {
            if ($groupUse->type === Use_::TYPE_NORMAL || $groupUse->type === Use_::TYPE_UNKNOWN) {
                $count += count($groupUse->uses);
            }
        }

        return $count;
    }
}
