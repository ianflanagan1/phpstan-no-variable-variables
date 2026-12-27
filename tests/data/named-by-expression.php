<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables\Tests\data\NamedByExpression;

/**
 * @return list<mixed>
 */
function read(int $i): array
{
    $field = 'total';
    $key = 'line-total';

    return [${'row' . $i}, ${'total'}, $$field, $$key];
}
