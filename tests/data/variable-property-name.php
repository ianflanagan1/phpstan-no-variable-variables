<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoVariableVariables\Tests\data\VariablePropertyName;

use stdClass;

final class Order
{
    public function __construct(
        public int $id,
        public int $total,
        private string $note,
    ) {
    }
}

final class Sealed
{
    public function __construct(
        private string $secret,
    ) {
    }
}

/**
 * @return list<mixed>
 */
function read(Order $order, ?Order $maybe, string $field, object $any, stdClass $data, Sealed $sealed): array
{
    $fixed = 'total';
    $either = $field === 'id' ? 'id' : 'total';

    return [
        $order->$field,
        $maybe?->$field,
        $order->{'total'},
        $order->$fixed,
        $order->$either,
        $any->$field,
        $data->$field,
        $sealed->$field,
    ];
}

function write(Order $order, Sealed $sealed, string $field): void
{
    $order->$field = 1;
    $sealed->$field = 'x';
}
