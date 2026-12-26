<?php

namespace App\Support;

use App\Models\Screenshot;

/**
 * What a mark points at beyond one box: several parts under one note, or
 * lines drawn by hand. Stored on the mark as `pointing`, cleaned here first,
 * since it comes from the browser. What the person wants done with it is the
 * mark's words and its ask (MarkAsk).
 */
class MarkPointing
{
    public const MAX_PARTS = ElementTarget::MAX_REFERENCES;

    public const MAX_STROKES = 12;

    public const MAX_POINTS = 400;

    /**
     * The parts at these indices in the shot's element map, in the order they
     * were picked, or [] when fewer than two are there.
     *
     * @param  array<int, mixed>  $indices
     * @return list<array<string, mixed>>
     */
    public static function parts(?Screenshot $shot, array $indices): array
    {
        $parts = ElementTarget::references($shot, array_values(array_filter($indices, 'is_int')));

        return count($parts) > 1 ? $parts : [];
    }

    /**
     * Hand-drawn lines as lists of [x, y] shares of the image. Anything that
     * isn't one is dropped.
     *
     * @return list<list<array{0: float, 1: float}>>
     */
    public static function strokes(mixed $raw): array
    {
        $strokes = [];
        $left = self::MAX_POINTS;

        foreach (array_slice(is_array($raw) ? array_values($raw) : [], 0, self::MAX_STROKES) as $line) {
            $points = [];

            foreach (array_slice(is_array($line) ? array_values($line) : [], 0, $left) as $point) {
                if (is_array($point) && is_numeric($point[0] ?? null) && is_numeric($point[1] ?? null)) {
                    $points[] = [self::share($point[0]), self::share($point[1])];
                }
            }

            if (count($points) > 1) {
                $strokes[] = $points;
                $left -= count($points);
            }
        }

        return $strokes;
    }

    /**
     * The box around everything drawn.
     *
     * @param  list<list<array{0: float, 1: float}>>  $strokes
     * @return array{x: float, y: float, w: float, h: float}
     */
    public static function bounds(array $strokes): array
    {
        $points = array_merge(...$strokes);
        [$xs, $ys] = [array_column($points, 0), array_column($points, 1)];

        return ['x' => min($xs), 'y' => min($ys), 'w' => max($xs) - min($xs), 'h' => max($ys) - min($ys)];
    }

    /**
     * The parts a drawing is about: what a loop goes round, and what each
     * line starts and ends on.
     *
     * @param  list<list<array{0: float, 1: float}>>  $strokes
     * @return list<array<string, mixed>>
     */
    public static function under(Screenshot $shot, array $strokes): array
    {
        $found = [];

        foreach ($strokes as $stroke) {
            $box = self::bounds([$stroke]);
            [$from, $to] = [$stroke[0], $stroke[count($stroke) - 1]];
            $loop = hypot($to[0] - $from[0], $to[1] - $from[1]) < max($box['w'], $box['h']) * 0.35;
            $on = $loop
                ? [ElementTarget::resolve($shot, $box['x'] + $box['w'] / 2, $box['y'] + $box['h'] / 2, $box)
                    ?? ElementTarget::resolve($shot, $box['x'] + $box['w'] / 2, $box['y'] + $box['h'] / 2, null)]
                : [ElementTarget::resolve($shot, $from[0], $from[1], null), ElementTarget::resolve($shot, $to[0], $to[1], null)];

            foreach (array_filter($on) as $part) {
                $found[] = self::holder($shot, $part);
            }
        }

        return ElementTarget::references($shot, array_values(array_unique($found)));
    }

    /**
     * Loose words and drawn labels belong to the link, button or heading
     * they're in, as they do for a click (js/element-pick).
     *
     * @param  array<string, mixed>  $part
     */
    protected static function holder(Screenshot $shot, array $part): int
    {
        $elements = $shot->elementMap()['elements'] ?? [];
        $parent = $elements[$part['index']]['parent'] ?? null;

        return in_array($part['kind'] ?? null, ['Text', 'Graphic'], true)
            && in_array($elements[$parent]['kind'] ?? null, ['Heading', 'Paragraph', 'Link', 'Button', 'List item', 'Label', 'Quote', 'Tab', 'Field'], true)
                ? $parent
                : $part['index'];
    }

    /**
     * Everything to draw on the picture for a mark, as shares of the image,
     * for x-mark-drawing. Null when its box says it all.
     *
     * @param  array<string, mixed>|null  $ask
     * @param  array<string, mixed>|null  $pointing
     * @param  array{w: float, h: float}  $css
     * @return array<string, mixed>|null
     */
    public static function drawing(?array $ask, ?array $pointing, array $css): ?array
    {
        return array_filter([
            'line' => MarkAsk::line($ask, $css),
            'landing' => MarkAsk::landing($ask, $css),
            'scale' => $ask['scale'] ?? null,
            'parts' => isset($pointing['strokes']) ? [] : self::areas($pointing, $css),
            'strokes' => $pointing['strokes'] ?? [],
        ]) ?: null;
    }

    /**
     * @param  array<string, mixed>|null  $pointing
     * @param  array{w: float, h: float}  $css
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    public static function areas(?array $pointing, array $css): array
    {
        return $css['w'] > 0 && $css['h'] > 0
            ? array_map(fn (array $part) => ElementTarget::area($part, $css), $pointing['parts'] ?? [])
            : [];
    }

    /**
     * What the agent gets: the parts as the page described them, each with
     * where it is on the picture, and any drawn lines.
     *
     * @param  array<string, mixed>|null  $pointing
     * @param  array{w: float, h: float}  $css
     * @return array<string, mixed>
     */
    public static function forAgent(?array $pointing, array $css): array
    {
        if (! $pointing) {
            return [];
        }

        $areas = self::areas($pointing, $css);

        return array_filter([
            'parts' => array_map(
                fn (array $part, int $at) => (ElementTarget::forAgent($part) ?? []) + ['area' => $areas[$at] ?? null],
                $pointing['parts'] ?? [], array_keys($pointing['parts'] ?? []),
            ),
            'drawn' => isset($pointing['strokes']),
            'strokes' => $pointing['strokes'] ?? [],
        ]);
    }

    protected static function share(mixed $value): float
    {
        return round(max(0.0, min(1.0, (float) $value)), 4);
    }
}
