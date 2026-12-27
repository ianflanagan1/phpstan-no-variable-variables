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
    public function test_a_variable_variable_that_is_read_is_reported_naming_the_variable_that_holds_the_name(): void
    {
        $this->analyse([__DIR__ . '/data/variable-variable.php'], [
            [
                '`$$name` reads a variable whose name `$name` holds, which PHPStan can\'t follow.',
                9,
                'Keep the values in an array keyed by name (`$values[$name]`).',
            ],
        ]);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new NoVariableVariablesRule(self::getContainer()->getByType(ExprPrinter::class));
    }
}
