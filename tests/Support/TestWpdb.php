<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Support;

final class TestWpdb
{
    public string $options = 'wp_options';
    public int $rowsDeleted = 1;
    public array $queries = [];

    public function prepare(string $query, mixed ...$args): string
    {
        $escaped = array_map(static fn (mixed $value): string => "'" . addslashes((string) $value) . "'", $args);
        return vsprintf($query, $escaped);
    }

    public function get_col(string $query): array
    {
        $this->queries[] = $query;
        if (preg_match("/option_name LIKE '([^']+)'/", $query, $matches) !== 1) {
            return [];
        }
        $pattern = str_replace('%', '', stripslashes($matches[1]));
        return array_values(array_filter(
            array_keys(WordPressState::$options),
            static fn (string $name): bool => str_starts_with($name, $pattern),
        ));
    }

    public function query(string $query): int
    {
        $this->queries[] = $query;
        if (preg_match("/DELETE FROM wp_options WHERE option_name = '([^']+)'/", $query, $matches) !== 1) {
            return 0;
        }
        $name = stripslashes($matches[1]);
        if ($this->rowsDeleted !== 1 || !array_key_exists($name, WordPressState::$options)) {
            return 0;
        }
        unset(WordPressState::$options[$name], WordPressState::$optionAutoload[$name]);
        return 1;
    }
}
