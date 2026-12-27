<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables\Tests\data\VariableVariable;

function read(string $name): mixed
{
    return $$name;
}
