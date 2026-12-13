<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt\Tests\Support;

/**
 * The three lock statements of WpdbStorage on an in-memory options table,
 * with MySQL's semantics for each.
 */
final class LockTableDouble
{
    public string $options = 'wp_options';
    public string $prefix = 'wp_';

    /** @var array<string, string> */
    public array $options_rows = [];

    public function prepare(string $query, mixed ...$args): string
    {
        return (string) json_encode([$query, $args]);
    }

    public function query(string $prepared): int
    {
        [$query, $args] = json_decode($prepared, true);
        if (str_starts_with($query, 'INSERT IGNORE')) {
            [, $name, $value] = $args;
            if (isset($this->options_rows[$name])) {
                return 0;
            }
            $this->options_rows[$name] = $value;
            return 1;
        }
        if (str_starts_with($query, 'UPDATE') && str_contains($query, "CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d")) {
            [, $value, $name, $now] = $args;
            $current = $this->options_rows[$name] ?? null;
            if ($current === null || (int) explode(':', $current, 2)[0] >= $now) {
                return 0;
            }
            $this->options_rows[$name] = $value;
            return 1;
        }
        if ($query === 'DELETE FROM %i WHERE option_name = %s AND option_value = %s') {
            [, $name, $value] = $args;
            if (($this->options_rows[$name] ?? null) !== $value) {
                return 0;
            }
            unset($this->options_rows[$name]);
            return 1;
        }
        if ($query === 'DELETE FROM %i WHERE option_name = %s') {
            unset($this->options_rows[$args[1]]);
            return 1;
        }
        throw new \LogicException('Unexpected statement: ' . $query);
    }
}
