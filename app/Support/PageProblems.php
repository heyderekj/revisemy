<?php

namespace App\Support;

use App\Models\Annotation;
use App\Models\Screenshot;
use Illuminate\Support\Str;

/**
 * What the capture found broken on the page while it was there: facts the
 * browser gives (CaptureSettleScript's collector), said plainly. The owner can
 * turn one into a mark; your agent gets them all with the screenshot.
 */
class PageProblems
{
    public const IMAGE = 'image';

    public const SCRIPT = 'script';

    public const CONTRAST = 'contrast';

    public const NAMES = 'names';

    public const SIDEWAYS = 'sideways';

    public const KINDS = [self::IMAGE, self::SCRIPT, self::SIDEWAYS, self::CONTRAST, self::NAMES];

    public const MAX = 12;

    /**
     * Clean copies of what the collector sent, pointing at the elements by
     * where they ended up. `key` names one on its shot.
     *
     * @param  array<int, int>  $moved
     * @return list<array<string, mixed>>
     */
    public static function sanitize(mixed $raw, array $moved): array
    {
        $problems = [];

        foreach (array_slice(is_array($raw) ? array_values($raw) : [], 0, self::MAX) as $problem) {
            if (! is_array($problem) || ! in_array($problem['kind'] ?? null, self::KINDS, true)) {
                continue;
            }

            $clean = array_filter([
                'kind' => $problem['kind'],
                'element' => is_int($problem['element'] ?? null) ? ($moved[$problem['element']] ?? null) : null,
                'detail' => ElementMap::text($problem['detail'] ?? null, 200),
                'ratio' => is_numeric($problem['ratio'] ?? null) ? round(max(1, min(21, (float) $problem['ratio'])), 1) : null,
                'need' => is_numeric($problem['need'] ?? null) ? round(max(1, min(21, (float) $problem['need'])), 1) : null,
                'count' => is_numeric($problem['count'] ?? null) && $problem['count'] > 1 ? min(999, (int) $problem['count']) : null,
                'by' => is_numeric($problem['by'] ?? null) ? max(1, min(10_000, (int) $problem['by'])) : null,
                'names' => array_values(array_filter(array_map(fn ($name) => ElementMap::text($name, 60), array_slice((array) ($problem['names'] ?? []), 0, 4)))),
            ], fn ($value) => $value !== null && $value !== []);

            $enough = match ($clean['kind']) {
                self::IMAGE, self::SCRIPT => isset($clean['detail']),
                self::CONTRAST => isset($clean['detail'], $clean['ratio'], $clean['need']),
                self::NAMES => count($clean['names'] ?? []) > 1,
                self::SIDEWAYS => isset($clean['by']),
            };

            if ($enough) {
                $key = substr(md5((string) json_encode($clean)), 0, 10);
                $problems[$key] ??= ['key' => $key] + $clean;
            }
        }

        return array_values($problems);
    }

    /**
     * What to show for each, and what the mark would say.
     *
     * @return list<array{key: string, kind: string, title: string, detail: string, body: string, element: ?int}>
     */
    public static function for(Screenshot $shot): array
    {
        return array_map(fn (array $problem) => [
            'key' => $problem['key'],
            'kind' => $problem['kind'],
            'title' => self::title($problem['kind']),
            'detail' => $detail = self::detail($problem),
            'body' => self::title($problem['kind']).': '.$detail,
            'element' => $problem['element'] ?? null,
        ], (array) ($shot->meta['problems'] ?? []));
    }

    /** @return array<string, mixed>|null */
    public static function find(Screenshot $shot, string $key): ?array
    {
        return collect(self::for($shot))->firstWhere('key', $key);
    }

    public static function severity(string $kind): string
    {
        return $kind === self::NAMES ? Annotation::SEVERITY_NIT : Annotation::SEVERITY_MUST_FIX;
    }

    protected static function title(string $kind): string
    {
        return match ($kind) {
            self::IMAGE => 'A picture didn’t load',
            self::SCRIPT => 'A script stopped',
            self::CONTRAST => 'Hard to read',
            self::NAMES => 'Two names for one button',
            self::SIDEWAYS => 'The page scrolls sideways',
        };
    }

    /** @param  array<string, mixed>  $problem */
    protected static function detail(array $problem): string
    {
        return match ($problem['kind']) {
            self::IMAGE => parse_url($problem['detail'], PHP_URL_PATH) ?: $problem['detail'],
            self::SCRIPT => $problem['detail'],
            self::CONTRAST => '“'.Str::limit($problem['detail'], 60, '…').'” has '.$problem['ratio'].':1 contrast. Aim for '.$problem['need'].':1.'
                .(($problem['count'] ?? 1) > 1 ? ' '.$problem['count'].' parts use these colors.' : ''),
            self::NAMES => collect($problem['names'])->map(fn (string $name) => '“'.$name.'”')->join(', ', ' and ').' do the same thing.',
            self::SIDEWAYS => 'It’s '.$problem['by'].'px wider than the screen.',
        };
    }
}
