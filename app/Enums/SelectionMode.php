<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How many entries an exhibition takes.
 *
 * Fixed is the usual case ("we hang twenty prints"). Percentage exists for
 * exhibitions whose intake should scale with how many people entered, so a
 * quiet month is not padded out with weak work and a busy one is not capped
 * at an arbitrary number.
 */
enum SelectionMode: string
{
    case Fixed = 'fixed';
    case Percentage = 'percentage';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => __('A fixed number'),
            self::Percentage => __('A percentage of judged entries'),
        };
    }

    /**
     * How many entries this mode takes out of a pool of $judged.
     *
     * Always at least one when there is anything to choose from: an exhibition
     * that ran, was judged, and selected nobody is a configuration mistake
     * rather than an outcome.
     */
    public function countFor(int $value, int $judged): int
    {
        if ($judged === 0) {
            return 0;
        }

        $take = match ($this) {
            self::Fixed => $value,
            // Rounded up, so 10% of 15 entries takes two rather than one.
            self::Percentage => (int) ceil($judged * $value / 100),
        };

        return max(1, min($take, $judged));
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_map(fn (self $case): string => $case->value, self::cases()),
            array_map(fn (self $case): string => $case->label(), self::cases()),
        );
    }
}
