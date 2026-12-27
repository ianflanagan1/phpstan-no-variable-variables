<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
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
                fn (array $target): IdentifierRuleError => $this->error($target[0], $target[1], true, $scope),
                [...self::targets($node->keyVar), ...self::targets($node->valueVar)],
            );
        }

        if (!$node instanceof Variable || !$node->name instanceof Expr) {
            return [];
        }

        return [$this->error($node, $node->name, $scope->isInExpressionAssign($node), $scope)];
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

    private function error(Variable $variable, Expr $name, bool $written, Scope $scope): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf(
            '`%s` %s a variable whose name %s, which PHPStan can\'t follow.',
            $this->variableVariable($name),
            $written ? 'writes' : 'reads',
            $this->nameSource($name),
        ))
            ->identifier('variable.variable')
            ->line($variable->getStartLine())
            ->tip($this->tip($name, $scope))
            ->build();
    }

    /**
     * What gives a variable variable its name, to follow "whose name": "`$name` holds", or "the expression `…` gives"
     */
    private function nameSource(Expr $name): string
    {
        return $name instanceof Variable
            ? sprintf('`%s` holds', $this->exprPrinter->printExpr($name))
            : sprintf('the expression `%s` gives', $this->exprPrinter->printExpr($name));
    }

    private function tip(Expr $name, Scope $scope): string
    {
        $identifier = self::identifier($name, $scope);

        if ($identifier === null) {
            return sprintf('Keep the values in an array keyed by name (`$values[%s]`).', $this->exprPrinter->printExpr($name));
        }

        return $name instanceof String_
            ? sprintf('Write `$%s`, naming the variable directly.', $identifier)
            : sprintf('Write `$%s`: `%s` always holds `\'%s\'`.', $identifier, $this->exprPrinter->printExpr($name), $identifier);
    }

    /**
     * The one name $name always gives, where it is one PHP lets code write directly
     */
    private static function identifier(Expr $name, Scope $scope): ?string
    {
        $names = $scope->getType($name)->getConstantStrings();

        if (count($names) !== 1) {
            return null;
        }

        $value = $names[0]->getValue();

        return preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $value) === 1 && $value !== 'this'
            ? $value
            : null;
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
