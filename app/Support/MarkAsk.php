<?php

namespace App\Support;

use App\Models\Annotation;
use App\Models\Screenshot;

/**
 * What a person asks for without typing it: remove this, move it over there,
 * put it inside that, make it like this one, bigger, smaller, more room. A
 * mark on several parts (MarkPointing) has asks of its own: line them up, put
 * them in this order, make them match. A mark's body opens with the ask in
 * words, so it reads the same everywhere; this is the exact version the agent
 * works from.
 */
class MarkAsk
{
    public const REMOVE = 'remove';

    public const MOVE = 'move';

    public const BIGGER = 'bigger';

    public const SMALLER = 'smaller';

    public const MATCH = 'match';

    public const ROOMIER = 'roomier';

    public const TIGHTER = 'tighter';

    public const ALIGN = 'align';

    public const ORDER = 'order';

    public const SAME = 'same';

    /** Two ways along one scale, by the name they share. */
    public const STEPS = [
        'Size' => [self::SMALLER, self::BIGGER],
        'Room' => [self::TIGHTER, self::ROOMIER],
    ];

    /** The place that puts a part in another one, not next to it. */
    public const INSIDE = 'inside';

    /** Where a moved part goes, by the other part, as it reads. */
    public const PLACES = [
        'above' => 'above',
        'below' => 'below',
        'left' => 'to the left of',
        'right' => 'to the right of',
        self::INSIDE => 'inside',
    ];

    /** How far a part can be pulled, in percent of the size it is now. */
    public const MIN_SCALE = 10;

    public const MAX_SCALE = 400;

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::REMOVE => 'Remove',
            self::MOVE => 'Move',
            self::BIGGER => 'Bigger',
            self::SMALLER => 'Smaller',
            self::MATCH => 'Match',
            self::ROOMIER => 'More room',
            self::TIGHTER => 'Less room',
        ];
    }

    /**
     * The asks for a mark on several parts.
     *
     * @return array<string, string>
     */
    public static function severalLabels(): array
    {
        return [
            self::REMOVE => 'Remove',
            self::ALIGN => 'Line up',
            self::ORDER => 'In order',
            self::SAME => 'Match',
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::labels() + self::severalLabels());
    }

    /**
     * An ask that says everything it needs to, or null. Moving a part or
     * matching it to another needs that other one, and a move the side; a
     * part can't go by itself or by something inside it, and can't be put
     * inside a part that already holds it. $scale is how big it should be, in
     * percent of now.
     *
     * @param  array<string, mixed>|null  $moving  the marked element, when there is one
     * @return array{do: string, place?: string, to?: array<string, mixed>, scale?: int}|null
     */
    public static function make(?string $do, ?Screenshot $shot = null, ?int $to = null, ?string $place = null, ?array $moving = null, ?int $scale = null, bool $several = false): ?array
    {
        if (! isset(($several ? self::severalLabels() : self::labels())[$do])) {
            return null;
        }

        if (! in_array($do, [self::MOVE, self::MATCH], true)) {
            $fits = $scale !== null && $scale >= self::MIN_SCALE && $scale <= self::MAX_SCALE
                && (($do === self::BIGGER && $scale > 100) || ($do === self::SMALLER && $scale < 100));

            return ['do' => $do] + ($fits ? ['scale' => $scale] : []);
        }

        if ($to === null || ($do === self::MOVE && ! isset(self::PLACES[$place])) || ! $shot?->hasElementTargets()) {
            return null;
        }

        $elements = array_values((array) ($shot->elementMap()['elements'] ?? []));
        $from = $moving['index'] ?? null;

        if (is_int($from) && (self::within($elements, $to, $from) || ($place === self::INSIDE && self::within($elements, $from, $to)))) {
            return null;
        }

        $target = ElementTarget::references($shot, [$to])[0] ?? null;

        return $target ? ['do' => $do] + ($do === self::MOVE ? ['place' => $place] : []) + ['to' => $target] : null;
    }

    /**
     * The ask in words: “Move this above Heading “Our farms”.” $parts are the
     * marked ones when there are several, in the order they were picked.
     *
     * @param  array<string, mixed>  $ask
     * @param  list<array<string, mixed>>  $parts
     */
    public static function sentence(array $ask, array $parts = []): string
    {
        $size = isset($ask['scale']) ? ', about '.$ask['scale'].'% of the size it is now' : '';

        return match ($ask['do']) {
            self::REMOVE => $parts ? 'Remove these.' : 'Remove this.',
            self::BIGGER => "Make this bigger{$size}.",
            self::SMALLER => "Make this smaller{$size}.",
            self::MOVE => 'Move this '.self::where($ask).'.',
            self::MATCH => 'Make this look like '.ElementTarget::summary($ask['to']).'.',
            self::ROOMIER => 'Give this more room.',
            self::TIGHTER => 'Give this less room.',
            self::ALIGN => 'Line these up.',
            self::ORDER => 'Put these in this order: '.implode(', ', array_map(
                fn (array $part, int $at) => ($at + 1).'. '.ElementTarget::summary($part), $parts, array_keys($parts),
            )).'.',
            self::SAME => 'Make these match.',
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
     * A mark's body: the ask, then anything the person added. Neither is
     * needed: a mark with no words says what its kind does.
     *
     * @param  array<string, mixed>|null  $ask
     * @param  list<array<string, mixed>>  $parts
     */
    public static function body(?array $ask, string $words, string $severity, array $parts = []): string
    {
        return trim(($ask === null ? '' : self::sentence($ask, $parts)).' '.$words) ?: Annotation::wordless($severity);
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
        if (($ask['do'] ?? null) !== self::MOVE || $ask['place'] === self::INSIDE || $css['w'] <= 0 || $css['h'] <= 0) {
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
     * The other part an ask points at, when it's the part itself and not a
     * line beside it: the one to go inside, or to look like.
     *
     * @param  array<string, mixed>|null  $ask
     * @param  array{w: float, h: float}  $css
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    public static function landing(?array $ask, array $css): ?array
    {
        return isset($ask['to']) && ($ask['place'] ?? self::INSIDE) === self::INSIDE && $css['w'] > 0 && $css['h'] > 0
            ? ElementTarget::area($ask['to'], $css)
            : null;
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
            'landing' => self::landing($ask, $css),
            'scale' => $ask['scale'] ?? null,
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
