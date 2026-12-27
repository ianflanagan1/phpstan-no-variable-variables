<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables\Tests\data\WrittenVariableVariable;

/**
 * @param array<string, string> $map
 * @param list<array{string}> $rows
 */
function write(string $name, string $value, array $map, array $rows): void
{
    $$name = $value;
    [$$name] = [$value];
    foreach ($map as $$name => $$value) {
    }
    foreach ($rows as [$$name]) {
    }
}
