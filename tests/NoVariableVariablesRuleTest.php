<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables\Tests;

use IanFlanagan\PhpstanRules\NoVariableVariables\NoVariableVariablesRule;
use Override;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoVariableVariablesRule>
 */
class NoVariableVariablesRuleTest extends RuleTestCase
{
    private const string VARIABLE_READ = '`$$name` reads a variable whose name `$name` holds, which PHPStan can\'t follow.';

    private const string VARIABLE_WRITTEN = '`$$name` writes a variable whose name `$name` holds, which PHPStan can\'t follow.';

    private const string ARRAY_TIP = 'Keep the values in an array keyed by name (`$values[$name]`).';

    public function test_a_variable_variable_that_is_read_is_reported_naming_the_variable_that_holds_the_name(): void
    {
        $this->analyse([__DIR__ . '/data/variable-variable.php'], [
            [self::VARIABLE_READ, 9, self::ARRAY_TIP],
        ]);
    }

    public function test_a_variable_variable_that_is_written_by_assignment_destructuring_or_foreach_is_reported_as_written(): void
    {
        $this->analyse([__DIR__ . '/data/written-variable-variable.php'], [
            [self::VARIABLE_WRITTEN, 13, self::ARRAY_TIP],
            [self::VARIABLE_WRITTEN, 14, self::ARRAY_TIP],
            [self::VARIABLE_WRITTEN, 15, self::ARRAY_TIP],
            ['`$$value` writes a variable whose name `$value` holds, which PHPStan can\'t follow.', 15, 'Keep the values in an array keyed by name (`$values[$value]`).'],
            [self::VARIABLE_WRITTEN, 17, self::ARRAY_TIP],
        ]);
    }

    public function test_a_variable_variable_named_by_an_expression_names_the_expression(): void
    {
        $this->analyse([__DIR__ . '/data/named-by-expression.php'], [
            [
                '`${\'row\' . $i}` reads a variable whose name the expression `\'row\' . $i` gives, which PHPStan can\'t follow.',
                15,
                'Keep the values in an array keyed by name (`$values[\'row\' . $i]`).',
            ],
            [
                '`${\'total\'}` reads a variable whose name the expression `\'total\'` gives, which PHPStan can\'t follow.',
                15,
                'Write `$total`, naming the variable directly.',
            ],
            [
                '`$$field` reads a variable whose name `$field` holds, which PHPStan can\'t follow.',
                15,
                'Write `$total`: `$field` always holds `\'total\'`.',
            ],
            [
                '`$$key` reads a variable whose name `$key` holds, which PHPStan can\'t follow.',
                15,
                'Keep the values in an array keyed by name (`$values[$key]`).',
            ],
        ]);
    }

    public function test_a_variable_property_name_is_reported_naming_the_class_and_its_declared_properties_the_code_can_reach(): void
    {
        $order = 'IanFlanagan\\PhpstanRules\\NoVariableVariables\\Tests\\data\\VariablePropertyName\\Order';
        $sealed = 'IanFlanagan\\PhpstanRules\\NoVariableVariables\\Tests\\data\\VariablePropertyName\\Sealed';

        $this->analyse([__DIR__ . '/data/variable-property-name.php'], [
            [
                "`\$order->\$field` reads a property of `{$order}` whose name `\$field` holds, which PHPStan can't follow.",
                36,
                "If `\$field` names one of `{$order}`'s declared properties (`\$id`, `\$total`), read each by its name in a `match` with no default arm: `match (\$field) { 'id' => \$order->id, 'total' => \$order->total }`. If it names data, keep the values in an array keyed by name (`\$values[\$field]`).",
            ],
            [
                "`\$maybe?->\$field` reads a property of `{$order}` whose name `\$field` holds, which PHPStan can't follow.",
                37,
                "If `\$field` names one of `{$order}`'s declared properties (`\$id`, `\$total`), read each by its name in a `match` with no default arm: `match (\$field) { 'id' => \$maybe?->id, 'total' => \$maybe?->total }`. If it names data, keep the values in an array keyed by name (`\$values[\$field]`).",
            ],
            [
                "`\$order->{'total'}` reads a property of `{$order}` whose name the expression `'total'` gives, which PHPStan can't follow.",
                38,
                'Write `$order->total`, naming the property directly.',
            ],
            [
                "`\$order->\$fixed` reads a property of `{$order}` whose name `\$fixed` holds, which PHPStan can't follow.",
                39,
                "Write `\$order->total`: `\$fixed` always holds `'total'`.",
            ],
            [
                "`\$order->\$either` reads a property of `{$order}` whose name `\$either` holds, which PHPStan can't follow.",
                40,
                "Read each property by its name in a `match` with no default arm: `match (\$either) { 'id' => \$order->id, 'total' => \$order->total }`.",
            ],
            [
                "`\$any->\$field` reads a property whose name `\$field` holds, which PHPStan can't follow.",
                41,
                'If `$field` names a declared property, read each by its name in a `match` with no default arm. If it names data, keep the values in an array keyed by name (`$values[$field]`).',
            ],
            [
                "`\$data->\$field` reads a property of `stdClass` whose name `\$field` holds, which PHPStan can't follow.",
                42,
                '`stdClass` declares no properties, so keep the values in an array keyed by name (`$values[$field]`).',
            ],
            [
                "`\$sealed->\$field` reads a property of `{$sealed}` whose name `\$field` holds, which PHPStan can't follow.",
                43,
                "`{$sealed}` declares no property this code can read, so keep the values in an array keyed by name (`\$values[\$field]`).",
            ],
            [
                "`\$order->\$field` writes a property of `{$order}` whose name `\$field` holds, which PHPStan can't follow.",
                49,
                "If `\$field` names one of `{$order}`'s declared properties (`\$id`, `\$total`), assign each by its name in a `match` with no default arm. If it names data, keep the values in an array keyed by name (`\$values[\$field]`).",
            ],
            [
                "`\$sealed->\$field` writes a property of `{$sealed}` whose name `\$field` holds, which PHPStan can't follow.",
                50,
                "`{$sealed}` declares no property this code can write, so keep the values in an array keyed by name (`\$values[\$field]`).",
            ],
        ]);
    }

    public function test_a_variable_static_property_name_is_reported_naming_the_class_and_its_static_properties(): void
    {
        $counter = 'IanFlanagan\\PhpstanRules\\NoVariableVariables\\Tests\\data\\VariableStaticPropertyName\\Counter';

        $this->analyse([__DIR__ . '/data/variable-static-property-name.php'], [
            [
                "`\$this->\$name` writes a property of `{$counter}` whose name `\$name` holds, which PHPStan can't follow.",
                23,
                "If `\$name` names one of `{$counter}`'s declared properties (`\$total`), assign each by its name in a `match` with no default arm. If it names data, keep the values in an array keyed by name (`\$values[\$name]`).",
            ],
            [
                "`Counter::\$\$name` reads a static property of `{$counter}` whose name `\$name` holds, which PHPStan can't follow.",
                26,
                "If `\$name` names one of `{$counter}`'s declared static properties (`\$hits`, `\$misses`), read each by its name in a `match` with no default arm: `match (\$name) { 'hits' => Counter::\$hits, 'misses' => Counter::\$misses }`. If it names data, keep the values in an array keyed by name (`\$values[\$name]`).",
            ],
            [
                "`\$class::\$\$name` reads a static property of `{$counter}` whose name `\$name` holds, which PHPStan can't follow.",
                26,
                "If `\$name` names one of `{$counter}`'s declared static properties (`\$hits`, `\$misses`), read each by its name in a `match` with no default arm: `match (\$name) { 'hits' => \$class::\$hits, 'misses' => \$class::\$misses }`. If it names data, keep the values in an array keyed by name (`\$values[\$name]`).",
            ],
            [
                "`self::\${'hits'}` reads a static property of `{$counter}` whose name the expression `'hits'` gives, which PHPStan can't follow.",
                26,
                'Write `self::$hits`, naming the static property directly.',
            ],
        ]);
    }

    public function test_variables_and_properties_named_in_the_code_are_allowed(): void
    {
        $this->analyse([__DIR__ . '/data/named-in-code.php'], []);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new NoVariableVariablesRule(self::getContainer()->getByType(ExprPrinter::class));
    }
}
