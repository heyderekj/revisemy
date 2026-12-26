<?php

namespace App\Support;

use App\Models\Screenshot;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A page captured at several sizes is one page: a mark on a part can cover
 * that part at every size, or stay with the one it was made on. Kept in the
 * mark's `pointing.sizes`, with where the part is on the other shots.
 */
class MarkSizes
{
    /**
     * This shot and the ones of the same page at other sizes, widest first,
     * or none when it's the only size.
     *
     * @param  Collection<int, Screenshot>  $screenshots
     * @return Collection<int, Screenshot>
     */
    public static function shots(Collection $screenshots, ?Screenshot $shot): Collection
    {
        $page = fn (Screenshot $shot) => $shot->captureFailed() || ! isset($shot->meta['css_width']) || ! (isset($shot->meta['viewport']) || isset($shot->meta['state']))
            ? null
            : json_encode([$shot->meta['page_url'] ?? null, $shot->meta['state'] ?? null]);

        if (! $shot || ($same = $page($shot)) === null) {
            return collect();
        }

        $sizes = $screenshots->filter(fn (Screenshot $other) => $page($other) === $same)
            ->sortByDesc(fn (Screenshot $other) => (int) $other->meta['css_width'])
            ->values();

        return $sizes->count() > 1 && $sizes->unique(fn (Screenshot $other) => (int) $other->meta['css_width'])->count() === $sizes->count()
            ? $sizes
            : collect();
    }

    /** "Desktop" for a "desktop-1280" capture, as in the size picker, or the width when the shot has no name for its size. */
    public static function label(Screenshot $shot): string
    {
        return is_string($name = $shot->meta['viewport'] ?? null) && $name !== ''
            ? Str::of($name)->before('-')->ucfirst()->toString()
            : (int) $shot->meta['css_width'].'px';
    }

    /**
     * A mark made on the widest size is about them all, until the person says
     * otherwise. One made on a narrower size is usually about that size.
     *
     * @param  Collection<int, Screenshot>  $screenshots
     */
    public static function coversAll(Collection $screenshots, Screenshot $shot): bool
    {
        return self::shots($screenshots, $shot)->first()?->is($shot) ?? false;
    }

    /**
     * Where the part a mark is on sits at the other sizes.
     *
     * @param  Collection<int, Screenshot>  $screenshots
     * @param  array<string, mixed>|null  $target
     * @return list<array{shot: int, size: string, area: array{x: float, y: float, w: float, h: float}}>
     */
    public static function elsewhere(Collection $screenshots, Screenshot $shot, ?array $target): array
    {
        if ($target === null) {
            return [];
        }

        return self::shots($screenshots, $shot)
            ->reject(fn (Screenshot $other) => $other->is($shot) || ! $other->hasElementTargets())
            ->map(fn (Screenshot $other) => ($part = self::same($target, $other->elementMap()['elements'] ?? [])) === null ? null : [
                'shot' => $other->id,
                'size' => self::label($other),
                'area' => ElementTarget::area($part, $other->cssSize()),
            ])
            ->filter()->values()->all();
    }

    /**
     * What a mark keeps: the sizes it's about, and where to find the part on
     * the others. Null when there's one size, or the part is on no other.
     *
     * @param  Collection<int, Screenshot>  $screenshots
     * @param  array<string, mixed>|null  $target
     * @return array{from: string, on: list<string>, also: list<array<string, mixed>>, of: int}|null
     */
    public static function for(Collection $screenshots, Screenshot $shot, ?array $target, ?bool $all = null): ?array
    {
        return self::make($screenshots, $shot, self::elsewhere($screenshots, $shot, $target), $all ?? self::coversAll($screenshots, $shot));
    }

    /**
     * @param  Collection<int, Screenshot>  $screenshots
     * @param  list<array<string, mixed>>  $elsewhere
     * @return array{from: string, on: list<string>, also: list<array<string, mixed>>, of: int}|null
     */
    public static function make(Collection $screenshots, Screenshot $shot, array $elsewhere, bool $all): ?array
    {
        $sizes = self::shots($screenshots, $shot);

        if ($sizes->isEmpty() || $elsewhere === []) {
            return null;
        }

        $also = $all ? $elsewhere : [];
        $covered = [$shot->id, ...array_column($also, 'shot')];

        return [
            'from' => self::label($shot),
            'on' => $sizes->whereIn('id', $covered)->map(fn (Screenshot $size) => self::label($size))->values()->all(),
            'also' => $also,
            'of' => $sizes->count(),
        ];
    }

    /**
     * Where a mark made on another size sits on this shot, if it covers it.
     *
     * @param  array<string, mixed>|null  $sizes
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    public static function areaOn(?array $sizes, Screenshot $shot): ?array
    {
        foreach ($sizes['also'] ?? [] as $other) {
            if ($other['shot'] === $shot->id) {
                return $other['area'];
            }
        }

        return null;
    }

    /** @param  array<string, mixed>|null  $sizes */
    public static function says(?array $sizes): ?string
    {
        return match (true) {
            ! $sizes => null,
            count($sizes['on']) === 1 => 'Only on '.$sizes['on'][0],
            count($sizes['on']) === $sizes['of'] && $sizes['of'] > 2 => 'On all '.$sizes['of'].' sizes',
            default => 'On '.collect($sizes['on'])->join(', ', ' and '),
        };
    }

    /**
     * The same part on another shot: by its place in the page, or by its
     * words when only one part there says them.
     *
     * @param  array<string, mixed>  $target
     * @param  list<array<string, mixed>>  $elements
     * @return array<string, mixed>|null
     */
    protected static function same(array $target, array $elements): ?array
    {
        $words = fn (array $part) => mb_substr((string) ($part['text'] ?? $part['label'] ?? ''), 0, 120);
        $alike = array_filter($elements, fn (array $element) => ($element['tag'] ?? null) === ($target['tag'] ?? null));

        foreach ($alike as $element) {
            if (isset($target['selector']) && ($element['selector'] ?? null) === $target['selector']
                && ($words($element) === $words($target) || $words($element) === '' || $words($target) === '')) {
                return $element;
            }
        }

        $said = $words($target) === '' ? [] : array_filter($alike, fn (array $element) => $words($element) === $words($target));

        return count($said) === 1 ? reset($said) : null;
    }
}
