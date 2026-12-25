<?php

namespace App\Enums\Concerns;

/**
 * Lets the front end build select lists from an enum.
 *
 * @phpstan-require-implements \BackedEnum
 */
trait HasOptions
{
    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case): array => ['value' => (string) $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
