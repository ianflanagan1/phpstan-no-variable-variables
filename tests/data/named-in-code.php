<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables\Tests\data\NamedInCode;

final class Order
{
    public static int $count = 0;

    public int $total = 0;

    public function total(): int
    {
        return $this->total + static::$count + self::$count;
    }
}

/**
 * @param class-string<Order> $class
 * @param array<string, int> $values
 * @param list<int> $counts
 *
 * @return list<mixed>
 */
function read(Order $order, ?Order $maybe, string $class, string $name, array $values, array $counts): array
{
    foreach ($counts as $key => $order->total) {
    }

    [$first] = $counts;

    return [
        $order->total,
        $maybe?->total,
        Order::$count,
        $class::$count,
        $order->total(),
        $order->$name(),
        $values[$name],
        $first,
        $key ?? null,
    ];
}
