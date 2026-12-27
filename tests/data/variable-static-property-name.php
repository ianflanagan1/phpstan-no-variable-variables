<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables\Tests\data\VariableStaticPropertyName;

final class Counter
{
    public static int $hits = 0;

    public static int $misses = 0;

    public int $total = 0;

    /**
     * @param class-string<Counter> $class
     * @param list<int> $counts
     *
     * @return list<mixed>
     */
    public function read(string $name, string $class, array $counts): array
    {
        foreach ($counts as $this->$name) {
        }

        return [Counter::$$name, $class::$$name, self::${'hits'}];
    }
}
