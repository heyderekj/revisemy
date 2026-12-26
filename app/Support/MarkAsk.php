<?php

namespace App\Support;

use App\Models\Screenshot;

/**
 * What a person asks for without typing it: remove this, move it over there,
 * make it bigger or smaller. A mark's body opens with the ask in words, so it
 * reads the same everywhere; this is the exact version the agent works from.
 */
class MarkAsk
{
    public const REMOVE = 'remove';

    public const MOVE = 'move';

    public const BIGGER = 'bigger';

    public const SMALLER = 'smaller';

    /** Which side of the other part a moved one goes, as it reads. */
    public const PLACES = [
        'above' => 'above',
        'below' => 'below',
        'left' => 'to the left of',
        'right' => 'to the right of',
    ];

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::REMOVE => 'Remove it',
            self::MOVE => 'Move it',
            self::BIGGER => 'Bigger',
            self::SMALLER => 'Smaller',
        ];
    }

    /**
     * An ask that says everything it needs to, or null. A move needs the part
     * it goes next to and the side; a part can't go next to itself or to
     * something inside it.
     *
     * @param  array<string, mixed>|null  $moving  the marked element, when there is one
     * @return array{do: string, place?: string, to?: array<string, mixed>}|null
     */
    public static function make(?string $do, ?Screenshot $shot = null, ?int $to = null, ?string $place = null, ?array $moving = null): ?array
    {
        if ($do !== self::MOVE) {
            return isset(self::labels()[$do]) ? ['do' => $do] : null;
        }

        if ($to === null || ! isset(self::PLACES[$place]) || ! $shot?->hasElementTargets()) {
            return null;
        }

        $elements = array_values((array) ($shot->elementMap()['elements'] ?? []));

        if (is_int($moving['index'] ?? null) && self::within($elements, $to, $moving['index'])) {
            return null;
        }

        $target = ElementTarget::references($shot, [$to])[0] ?? null;

        return $target ? ['do' => self::MOVE, 'place' => $place, 'to' => $target] : null;
    }

    /**
     * The ask in words: “Move this above Heading “Our farms”.”
     *
     * @param  array<string, mixed>  $ask
     */
    public static function sentence(array $ask): string
    {
        return match ($ask['do']) {
            self::REMOVE => 'Remove this.',
            self::BIGGER => 'Make this bigger.',
            self::SMALLER => 'Make this smaller.',
            self::MOVE => 'Move this '.self::where($ask).'.',
        };
    }

    /**
     * Where a moved part goes: above Heading “Our farms”.
     *
     * @param  array<string, mixed>  $ask
     */
    public static function where(array $ask): string
    {
        return self::PLACES[$ask['place']].' '.ElementTarget::summary($ask['to']);
    }

    /**
     * A mark's body: the ask, then anything the person added.
     *
     * @param  array<string, mixed>|null  $ask
     */
    public static function body(?array $ask, string $words): string
    {
        return $ask === null ? $words : trim(self::sentence($ask).' '.$words);
    }

    /**
     * The line a moved part lands on, as shares of the image.
     *
     * @param  array<string, mixed>|null  $ask
     * @param  array{w: float, h: float}  $css
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    public static function line(?array $ask, array $css): ?array
    {
        if (($ask['do'] ?? null) !== self::MOVE || $css['w'] <= 0 || $css['h'] <= 0) {
            return null;
        }

        $box = ElementTarget::area($ask['to'], $css);

        return match ($ask['place']) {
            'above' => ['h' => 0.0] + $box,
            'below' => ['y' => $box['y'] + $box['h'], 'h' => 0.0] + $box,
            'left' => ['w' => 0.0] + $box,
            'right' => ['x' => $box['x'] + $box['w'], 'w' => 0.0] + $box,
        };
    }

    /**
     * @param  array<string, mixed>|null  $ask
     * @param  array{w: float, h: float}  $css
     * @return array<string, mixed>|null
     */
    public static function forAgent(?array $ask, array $css): ?array
    {
        return $ask === null ? null : array_filter([
            'do' => $ask['do'],
            'place' => $ask['place'] ?? null,
            'to' => ElementTarget::forAgent($ask['to'] ?? null),
            'line' => self::line($ask, $css),
        ]);
    }

    /**
     * Whether $index is $ancestor or sits inside it.
     *
     * @param  list<array<string, mixed>>  $elements
     */
    protected static function within(array $elements, int $index, int $ancestor): bool
    {
        for ($at = $index, $seen = 0; is_int($at) && $seen++ < 64; $at = $elements[$at]['parent'] ?? null) {
            if ($at === $ancestor) {
                return true;
            }
        }

        return false;
    }
}
