<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\TypeCombinator;

/**
 * Reports a variable variable or a variable property name, which an expression gives at run time,
 * so PHPStan can't follow it to a declaration:
 *
 * ```php
 * $$name; ${'row' . $i}; $order->$field; $order?->$field; $order->{'total'}; Order::$$name;
 * ```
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

        // PHPStan analyses `$o?->$name` as `$o->$name` too, a node it marks as virtual, which would report it twice.
        if (!$node instanceof Expr || $node->getAttribute('virtualNullsafePropertyFetch') === true) {
            return [];
        }

        $name = self::name($node);

        return $name === null
            ? []
            : [$this->error($node, $name, $scope->isInExpressionAssign($node), $scope)];
    }

    /**
     * The expression that gives $expr its variable or property name, where $expr is a variable variable or a
     * variable property name
     */
    private static function name(Expr $expr): ?Expr
    {
        $isNamedAccess = $expr instanceof Variable
            || $expr instanceof PropertyFetch
            || $expr instanceof NullsafePropertyFetch
            || $expr instanceof StaticPropertyFetch;

        return $isNamedAccess && $expr->name instanceof Expr ? $expr->name : null;
    }

    /**
     * The variable variables and variable property names a foreach loop's key or value target writes, itself or
     * by destructuring, each paired with the expression that gives its name
     *
     * @return list<array{Expr, Expr}>
     */
    private static function targets(?Expr $target): array
    {
        if ($target === null) {
            return [];
        }

        $name = self::name($target);

        if ($name !== null) {
            return [[$target, $name]];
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

    private function error(Expr $access, Expr $name, bool $written, Scope $scope): IdentifierRuleError
    {
        $class = self::classReflection($access, $scope);

        return RuleErrorBuilder::message(sprintf(
            '`%s` %s %s whose name %s, which PHPStan can\'t follow.',
            $this->code($access, $this->member($name, self::isNamedAfterDollar($access))),
            $written ? 'writes' : 'reads',
            self::noun($access, $class),
            $name instanceof Variable
                ? sprintf('`%s` holds', $this->exprPrinter->printExpr($name))
                : sprintf('the expression `%s` gives', $this->exprPrinter->printExpr($name)),
        ))
            ->identifier('variable.variable')
            ->line($access->getStartLine())
            ->tip($this->tip($access, $name, $class, $written, $scope))
            ->build();
    }

    /**
     * What $access reaches: "a variable", "a property of `Order`", "a static property"
     */
    private static function noun(Expr $access, ?ClassReflection $class): string
    {
        if ($access instanceof Variable) {
            return 'a variable';
        }

        $noun = $access instanceof StaticPropertyFetch ? 'a static property' : 'a property';

        return $class === null ? $noun : sprintf('%s of `%s`', $noun, $class->getDisplayName());
    }

    private function tip(Expr $access, Expr $name, ?ClassReflection $class, bool $written, Scope $scope): string
    {
        $printedName = $this->exprPrinter->printExpr($name);
        $arrayTip = sprintf('keep the values in an array keyed by name (`$values[%s]`)', $printedName);
        $names = self::identifiers($name, $scope, $access instanceof Variable);
        $static = $access instanceof StaticPropertyFetch;
        $noun = match (true) {
            $access instanceof Variable => 'variable',
            $static => 'static property',
            default => 'property',
        };

        if (count($names) === 1) {
            $direct = $this->code($access, (self::isNamedAfterDollar($access) ? '$' : '') . $names[0]);

            return $name instanceof String_
                ? sprintf('Write `%s`, naming the %s directly.', $direct, $noun)
                : sprintf('Write `%s`: `%s` always holds `\'%s\'`.', $direct, $printedName, $names[0]);
        }

        if ($access instanceof Variable) {
            return ucfirst($arrayTip) . '.';
        }

        $verb = $written ? 'assign' : 'read';

        if (count($names) > 1) {
            return $written
                ? sprintf('Assign each %s by its name in a `match` with no default arm.', $noun)
                : sprintf('Read each %s by its name in a `match` with no default arm: %s.', $noun, $this->match($access, $printedName, $names));
        }

        if ($class === null) {
            return sprintf('If `%s` names a declared %s, %s each by its name in a `match` with no default arm. If it names data, %s.', $printedName, $noun, $verb, $arrayTip);
        }

        $declared = self::declaredProperties($class, $static, $written, $scope);

        if ($declared === []) {
            return sprintf(
                '`%s` declares %s, so %s.',
                $class->getDisplayName(),
                self::declaresAny($class, $static) ? sprintf('no %s this code can %s', $noun, $written ? 'write' : 'read') : sprintf('no %s', $static ? 'static properties' : 'properties'),
                $arrayTip,
            );
        }

        return sprintf(
            'If `%s` names one of `%s`\'s declared %s (%s), %s each by its name in a `match` with no default arm%s. If it names data, %s.',
            $printedName,
            $class->getDisplayName(),
            $static ? 'static properties' : 'properties',
            implode(', ', array_map(static fn (string $property): string => sprintf('`$%s`', $property), $declared)),
            $verb,
            $written ? '' : ': ' . $this->match($access, $printedName, $declared),
            $arrayTip,
        );
    }

    /**
     * A match on $printedName that reads each of $properties by its name: `match ($field) { 'id' => $order->id }`
     *
     * @param list<string> $properties
     */
    private function match(Expr $access, string $printedName, array $properties): string
    {
        $arms = array_map(
            fn (string $property): string => sprintf(
                '\'%s\' => %s',
                $property,
                $this->code($access, (self::isNamedAfterDollar($access) ? '$' : '') . $property),
            ),
            $properties,
        );

        return sprintf('`match (%s) { %s }`', $printedName, implode(', ', $arms));
    }

    /**
     * The code of $access with $member in place of its name: for `$order->$field`, `$order->` then $member
     */
    private function code(Expr $access, string $member): string
    {
        return match (true) {
            $access instanceof PropertyFetch => $this->exprPrinter->printExpr($access->var) . '->' . $member,
            $access instanceof NullsafePropertyFetch => $this->exprPrinter->printExpr($access->var) . '?->' . $member,
            $access instanceof StaticPropertyFetch => $this->className($access) . '::' . $member,
            default => $member,
        };
    }

    /**
     * How the name $name is written after `$`, `->` or `::`: `$$name` and `${'row' . $i}` for a variable or a
     * static property, `$name` and `{'total'}` after `->`
     */
    private function member(Expr $name, bool $afterDollar): string
    {
        if ($name instanceof Variable) {
            return ($afterDollar ? '$' : '') . $this->exprPrinter->printExpr($name);
        }

        return ($afterDollar ? '$' : '') . '{' . $this->exprPrinter->printExpr($name) . '}';
    }

    /**
     * Whether code writes $access's name after a `$`, as for a variable or a static property
     */
    private static function isNamedAfterDollar(Expr $access): bool
    {
        return $access instanceof Variable || $access instanceof StaticPropertyFetch;
    }

    private function className(StaticPropertyFetch $access): string
    {
        if (!$access->class instanceof Name) {
            return $this->exprPrinter->printExpr($access->class);
        }

        $originalName = $access->class->getAttribute('originalName');

        return ($originalName instanceof Name ? $originalName : $access->class)->toString();
    }

    /**
     * The one class whose property $access reaches, where PHPStan knows it
     */
    private static function classReflection(Expr $access, Scope $scope): ?ClassReflection
    {
        $type = match (true) {
            $access instanceof PropertyFetch => $scope->getType($access->var),
            $access instanceof NullsafePropertyFetch => TypeCombinator::removeNull($scope->getType($access->var)),
            $access instanceof StaticPropertyFetch => $access->class instanceof Name
                ? $scope->resolveTypeByName($access->class)
                : $scope->getType($access->class)->getObjectTypeOrClassStringObjectType(),
            default => null,
        };

        $classes = $type?->getObjectClassReflections() ?? [];

        return count($classes) === 1 ? $classes[0] : null;
    }

    /**
     * The names $name can give, where it gives only names PHP lets code write directly; otherwise none
     *
     * @return list<string>
     */
    private static function identifiers(Expr $name, Scope $scope, bool $ofVariable): array
    {
        $names = [];

        foreach ($scope->getType($name)->getConstantStrings() as $constant) {
            $value = $constant->getValue();

            if (preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $value) !== 1 || ($ofVariable && $value === 'this')) {
                return [];
            }

            $names[] = $value;
        }

        return $names;
    }

    /**
     * The names of $class's declared properties, static or not, that code in $scope can read, or write
     *
     * @return list<string>
     */
    private static function declaredProperties(ClassReflection $class, bool $static, bool $written, Scope $scope): array
    {
        $names = [];

        foreach ($class->getNativeReflection()->getProperties() as $property) {
            $reflection = $class->getNativeProperty($property->getName());
            $reachable = $written ? $scope->canWriteProperty($reflection) : $scope->canReadProperty($reflection);

            if ($property->isStatic() === $static && $reachable) {
                $names[] = $property->getName();
            }
        }

        return $names;
    }

    private static function declaresAny(ClassReflection $class, bool $static): bool
    {
        foreach ($class->getNativeReflection()->getProperties() as $property) {
            if ($property->isStatic() === $static) {
                return true;
            }
        }

        return false;
    }
}
