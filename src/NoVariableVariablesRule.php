<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a variable variable, whose name an expression gives at run time, which PHPStan can't follow.
 *
 * @implements Rule<Node>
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
        return Node::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        // PHPStan visits no node of a foreach loop's key or value target, so the loop reports them.
        if ($node instanceof Foreach_) {
            return array_map(
                fn (array $target): IdentifierRuleError => $this->error($target[0], $target[1], true),
                [...self::targets($node->keyVar), ...self::targets($node->valueVar)],
            );
        }

        if (!$node instanceof Variable || !$node->name instanceof Expr) {
            return [];
        }

        return [$this->error($node, $node->name, $scope->isInExpressionAssign($node))];
    }

    /**
     * The variable variables a foreach loop's key or value target writes, itself or by destructuring,
     * each paired with the expression that gives its name
     *
     * @return list<array{Variable, Expr}>
     */
    private static function targets(?Expr $target): array
    {
        if ($target instanceof Variable) {
            return $target->name instanceof Expr ? [[$target, $target->name]] : [];
        }

        if (!$target instanceof List_ && !$target instanceof Array_) {
            return [];
        }

        $targets = [];

        foreach ($target->items as $item) {
            array_push($targets, ...self::targets($item?->value));
        }

        return $targets;
    }

    private function error(Variable $variable, Expr $name, bool $written): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf(
            '`%s` %s a variable whose name `%s` holds, which PHPStan can\'t follow.',
            $this->variableVariable($name),
            $written ? 'writes' : 'reads',
            $this->exprPrinter->printExpr($name),
        ))
            ->identifier('variable.variable')
            ->line($variable->getStartLine())
            ->tip(sprintf('Keep the values in an array keyed by name (`$values[%s]`).', $this->exprPrinter->printExpr($name)))
            ->build();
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
