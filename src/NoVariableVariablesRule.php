<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a variable variable, whose name an expression gives at run time, which PHPStan can't follow.
 *
 * @implements Rule<Expr>
 */
final readonly class NoVariableVariablesRule implements Rule
{
    public function __construct(
        private ExprPrinter $exprPrinter,
    ) {
    }

    #[Override]
    public function getNodeType(): string
    {
        return Expr::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node instanceof Variable || !$node->name instanceof Expr) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                '`%s` reads a variable whose name `%s` holds, which PHPStan can\'t follow.',
                $this->variableVariable($node->name),
                $this->exprPrinter->printExpr($node->name),
            ))
                ->identifier('variable.variable')
                ->tip(sprintf('Keep the values in an array keyed by name (`$values[%s]`).', $this->exprPrinter->printExpr($node->name)))
                ->build(),
        ];
    }

    /**
     * The code of a variable variable named by $name, as it is usually written: `$$name`, or `${expr}`
     */
    private function variableVariable(Expr $name): string
    {
        return $name instanceof Variable
            ? '$' . $this->exprPrinter->printExpr($name)
            : '${' . $this->exprPrinter->printExpr($name) . '}';
    }
}
