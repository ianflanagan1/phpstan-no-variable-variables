# phpstan-no-variable-variables

A PHPStan rule that reports variable variables and variable property names: code whose variable or property name an expression gives at run time, which PHPStan can't follow to a declaration.

## Installation

```sh
composer require --dev ianflanagan1/phpstan-no-variable-variables
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) the rule is enabled automatically. Otherwise, include it in your `phpstan.neon`:

```neon
includes:
    - vendor/ianflanagan1/phpstan-no-variable-variables/rules.neon
```

Requires PHP 8.3+ and PHPStan 2.1+.

## What it reports

Every form PHP's manual calls a variable variable or a variable property name:

- `$$name` and `${expr}`, read or written, in an assignment, destructuring or a `foreach` loop's key or value
- `$o->$name`, `$o?->$name` and `$o->{expr}`
- `Order::$$name`, `$class::$$name` and `Order::${expr}`

PHPStan can't follow a name an expression gives at run time to a declaration, so it can't check the value's type; a variable variable that is written also leaves PHPStan unsure of every other variable in the function.

Identifier: `variable.variable`.

Each message names the code, whether it reads or writes, the class whose property it reaches where PHPStan knows it, and what gives the name. The tip gives the fix for the case, from what PHPStan knows of the name and the class. In these examples, `Order` is:

```php
final class Order
{
    public static int $count = 0;

    public function __construct(
        public int $id,
        public int $total,
    ) {
    }
}
```

A variable variable:

```php
return $$name;
```

```text
`$$name` reads a variable whose name `$name` holds, which PHPStan can't follow.
💡 Keep the values in an array keyed by name (`$values[$name]`).
```

```php
foreach ($map as $$name => $value) {
```

```text
`$$name` writes a variable whose name `$name` holds, which PHPStan can't follow.
💡 Keep the values in an array keyed by name (`$values[$name]`).
```

```php
return ${'row' . $i};
```

```text
`${'row' . $i}` reads a variable whose name the expression `'row' . $i` gives, which PHPStan can't follow.
💡 Keep the values in an array keyed by name (`$values['row' . $i]`).
```

A name that is always one identifier, whether a literal or a variable PHPStan knows the value of:

```php
return ${'total'};
```

```text
`${'total'}` reads a variable whose name the expression `'total'` gives, which PHPStan can't follow.
💡 Write `$total`, naming the variable directly.
```

```php
$fixed = 'total';

return $order->$fixed;
```

```text
`$order->$fixed` reads a property of `Order` whose name `$fixed` holds, which PHPStan can't follow.
💡 Write `$order->total`: `$fixed` always holds `'total'`.
```

A property name that is one of a few identifiers:

```php
$either = $field === 'id' ? 'id' : 'total';

return $order->$either;
```

```text
`$order->$either` reads a property of `Order` whose name `$either` holds, which PHPStan can't follow.
💡 Read each property by its name in a `match` with no default arm: `match ($either) { 'id' => $order->id, 'total' => $order->total }`.
```

A property name PHPStan knows only as a string, on a class it knows, listing the declared properties the code can reach:

```php
return $order->$field;
```

```text
`$order->$field` reads a property of `Order` whose name `$field` holds, which PHPStan can't follow.
💡 If `$field` names one of `Order`'s declared properties (`$id`, `$total`), read each by its name in a `match` with no default arm: `match ($field) { 'id' => $order->id, 'total' => $order->total }`. If it names data, keep the values in an array keyed by name (`$values[$field]`).
```

```php
$order->$field = 1;
```

```text
`$order->$field` writes a property of `Order` whose name `$field` holds, which PHPStan can't follow.
💡 If `$field` names one of `Order`'s declared properties (`$id`, `$total`), assign each by its name in a `match` with no default arm. If it names data, keep the values in an array keyed by name (`$values[$field]`).
```

```php
return Order::$$name;
```

```text
`Order::$$name` reads a static property of `Order` whose name `$name` holds, which PHPStan can't follow.
💡 If `$name` names one of `Order`'s declared static properties (`$count`), read each by its name in a `match` with no default arm: `match ($name) { 'count' => Order::$count }`. If it names data, keep the values in an array keyed by name (`$values[$name]`).
```

On a class with no property the code can reach:

```php
function read(stdClass $data, string $field): mixed
{
    return $data->$field;
}
```

```text
`$data->$field` reads a property of `stdClass` whose name `$field` holds, which PHPStan can't follow.
💡 `stdClass` declares no properties, so keep the values in an array keyed by name (`$values[$field]`).
```

A class whose properties are all private, read from outside it, gets "`Sealed` declares no property this code can read, so keep the values in an array keyed by name (`$values[$field]`)."

On an object whose class PHPStan doesn't know:

```php
function read(object $any, string $field): mixed
{
    return $any->$field;
}
```

```text
`$any->$field` reads a property whose name `$field` holds, which PHPStan can't follow.
💡 If `$field` names a declared property, read each by its name in a `match` with no default arm. If it names data, keep the values in an array keyed by name (`$values[$field]`).
```

## What it allows

A variable or property the code names: `$total`, `$order->total`, `$order?->total`, `Order::$count`, `static::$count`, and `$class::$count` (the class from a variable, but the property named). It doesn't report method calls (`$order->$method()`) or `new $class`, which are calls through a name rather than variable variables.

## Development

The tools come from [devbox](https://www.jetify.com/devbox) and the tasks from [Task](https://taskfile.dev):

```sh
devbox run -- task setup   # once after cloning: install the Composer dependencies and turn on the git pre-commit hook
devbox run -- task check   # PHP-CS-Fixer, PHPStan and PHPUnit, failing on any problem
```

Before each commit the hook runs `task pre-commit`, which formats with PHP-CS-Fixer, then runs PHPStan and PHPUnit. Stage everything first (`git add -A`): the hook refuses a commit that leaves changes unstaged or files untracked.

To run parallel Claude Code sessions, each in its own worktree, start each with `task agent:start` from the repository root. That needs the agent-worktrees repository checked out at `~/projects/go/agent-worktrees`; the other tasks work without it.

The test in `tests/` is built on PHPStan's `RuleTestCase`, with fixture files in `tests/data/`. The fixtures break the rule on purpose, so PHPStan and PHP-CS-Fixer skip them.

## License

MIT
