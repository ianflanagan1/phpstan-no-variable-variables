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

    #[Override]
    protected function getRule(): Rule
    {
        return new NoVariableVariablesRule(self::getContainer()->getByType(ExprPrinter::class));
    }
}
