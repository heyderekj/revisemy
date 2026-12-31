<?php

namespace App\Support;

use App\Models\Annotation;
use App\Models\Screenshot;

/**
 * Board mark preview focus: always full image width, vertical crop around the mark.
 */
class MarkFocus
{
    public const REGION_PAD = 0.08;

    /** Extra vertical context for point marks (normalized), on top of the target band. */
    public const POINT_PAD = 0.02;

    /**
     * Target pixel aspect (w/h) for the preview band — wide sheet, so prefer landscape.
     * Full-width crop height is derived from this.
     */
    public const TARGET_RATIO = 1.6;

    /** Never make the vertical band taller than this pixel aspect (w/h). */
    public const RATIO_MIN = 0.85;

    public const MIN_WINDOW_H = 0.04;

    /**
     * @return array{
     *     window: array{x: float, y: float, w: float, h: float},
     *     overlay: array{x: float, y: float, w: float, h: float}|null,
     *     point: array{x: float, y: float}|null,
     *     ratio: float,
     *     bg_style: string
     * }
     */
    public static function forMark(Annotation $mark, ?string $imageUrl = null): array
    {
        $shot = $mark->screenshot;
        $region = $mark->region();
        $url = $imageUrl ?? $shot?->url() ?? '';
        $focusX = (float) $mark->x;
        $focusY = (float) $mark->y;

        if ($region) {
            $focusX = $region['x'] + ($region['w'] / 2);
            $focusY = $region['y'] + ($region['h'] / 2);
            $window = self::windowAround($mark, $region);
            $overlay = self::toCropLocal($region, $window);
            $point = null;
        } elseif (isset($mark->pointing['whole'])) {
            $window = self::windowFromPoint(0.5, 0, $shot);
            $overlay = $point = null;
        } else {
            $window = self::windowFromPoint($focusX, $focusY, $shot);
            $overlay = null;
            $point = [
                'x' => self::clamp01($focusX),
                'y' => self::clamp01(($focusY - $window['y']) / max($window['h'], 0.0001)),
            ];
        }

        $ratio = self::trueAspectRatio($window, $shot);

        return [
            'window' => $window,
            'overlay' => $overlay,
            'point' => $point,
            ...self::drawnIn($mark, $window),
            'ratio' => $ratio,
            'bg_style' => self::backgroundStyle($url, $window),
        ];
    }

    /**
     * The band around a mark: all its parts when they fit in one, else the
     * part it sits on.
     *
     * @param  array{x: float, y: float, w: float, h: float}  $region
     * @return array{x: float, y: float, w: float, h: float}
     */
    protected static function windowAround(Annotation $mark, array $region): array
    {
        $areas = $mark->screenshot ? MarkPointing::areas($mark->pointing, $mark->screenshot->cssSize()) : [];

        if ($areas !== []) {
            $top = min($region['y'], ...array_column($areas, 'y'));
            $bottom = max($region['y'] + $region['h'], ...array_map(fn (array $area) => $area['y'] + $area['h'], $areas));
            $window = self::windowFromRegion(['y' => $top, 'h' => $bottom - $top] + $region, $mark->screenshot);

            if ($window['y'] <= $top + 0.0001 && $bottom - 0.0001 <= $window['y'] + $window['h']) {
                return $window;
            }
        }

        return self::windowFromRegion($region, $mark->screenshot);
    }

    /**
     * The mark's other parts, drawn lines and words that fall in the band, in
     * the band's own shares.
     *
     * @param  array{x: float, y: float, w: float, h: float}  $window
     * @return array{parts?: list<array{x: float, y: float, w: float, h: float, n: int}>, strokes?: list<list<array{0: float, 1: float}>>, pen?: string, words?: list<array{x: float, y: float, w: float, h: float}>}
     */
    protected static function drawnIn(Annotation $mark, array $window): array
    {
        $drawing = $mark->pointing ? $mark->drawing() : null;
        $parts = [];

        foreach ($drawing['parts'] ?? [] as $at => $part) {
            if ($part['y'] >= $window['y'] - 0.0001 && $part['y'] + $part['h'] <= $window['y'] + $window['h'] + 0.0001) {
                $parts[] = self::toCropLocal($part, $window) + ['n' => $at + 1];
            }
        }

        return array_filter([
            'parts' => $parts,
            'strokes' => array_map(fn (array $line) => array_map(fn (array $point) => [
                round(($point[0] - $window['x']) / $window['w'], 4),
                round(($point[1] - $window['y']) / $window['h'], 4),
            ], $line), $drawing['strokes'] ?? []),
            'pen' => $drawing['pen'] ?? null,
            'words' => array_map(fn (array $line) => self::toCropLocal($line, $window), $drawing['words'] ?? []),
        ]);
    }

    /** @return array{window: array{x: float, y: float, w: float, h: float}, ratio: float} */
    public static function forComparison(Annotation $mark): array
    {
        $window = $mark->region() ?? self::windowFromPoint((float) $mark->x, (float) $mark->y, $mark->screenshot);

        return ['window' => $window, 'ratio' => max(0.01, self::trueAspectRatio($window, $mark->screenshot))];
    }

    /**
     * Full-width vertical band covering the region (+ pad), at least the target band height.
     *
     * @param  array{x: float, y: float, w: float, h: float}  $region
     * @return array{x: float, y: float, w: float, h: float}
     */
    public static function windowFromRegion(array $region, ?Screenshot $shot = null): array
    {
        $cy = $region['y'] + ($region['h'] / 2);
        $needed = $region['h'] + (2 * self::REGION_PAD);
        $band = max($needed, self::targetBandHeight($shot));
        $window = self::fullWidthBand($cy, $band, $shot);

        return self::capBandHeight($window, $shot, $cy);
    }

    /**
     * Full-width vertical band centered on the point.
     *
     * @return array{x: float, y: float, w: float, h: float}
     */
    public static function windowFromPoint(float $x, float $y, ?Screenshot $shot = null): array
    {
        $band = self::targetBandHeight($shot) + self::POINT_PAD;
        $window = self::fullWidthBand($y, $band, $shot);

        return self::capBandHeight($window, $shot, $y);
    }

    /**
     * Normalized height of a full-width band with ~TARGET_RATIO pixel aspect.
     */
    public static function targetBandHeight(?Screenshot $shot): float
    {
        [$imgW, $imgH] = self::imageSize($shot);
        $h = $imgW / (self::TARGET_RATIO * $imgH);

        return max(min($h, 1.0), self::MIN_WINDOW_H);
    }

    /**
     * @return array{x: float, y: float, w: float, h: float}
     */
    public static function fullWidthBand(float $focusY, float $h, ?Screenshot $shot = null): array
    {
        $h = max(min($h, 1.0), self::MIN_WINDOW_H);
        $y = $focusY - ($h / 2);

        if ($y < 0) {
            $y = 0;
        }
        if ($y + $h > 1) {
            $y = max(0.0, 1.0 - $h);
        }
        $h = min($h, 1.0 - $y);

        return [
            'x' => 0.0,
            'y' => self::clamp01($y),
            'w' => 1.0,
            'h' => max(min($h, 1.0), self::MIN_WINDOW_H),
        ];
    }

    /**
     * Cap band height so pixel aspect stays >= RATIO_MIN (preview never absurdly tall).
     *
     * @param  array{x: float, y: float, w: float, h: float}  $window
     * @return array{x: float, y: float, w: float, h: float}
     */
    public static function capBandHeight(array $window, ?Screenshot $shot, float $focusY): array
    {
        [$imgW, $imgH] = self::imageSize($shot);
        $maxH = $imgW / (self::RATIO_MIN * $imgH);
        $maxH = max(min($maxH, 1.0), self::MIN_WINDOW_H);

        if ($window['h'] <= $maxH + 0.0001) {
            return $window;
        }

        return self::fullWidthBand($focusY, $maxH, $shot);
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}  $rect
     * @param  array{x: float, y: float, w: float, h: float}  $window
     * @return array{x: float, y: float, w: float, h: float}
     */
    public static function toCropLocal(array $rect, array $window): array
    {
        $ww = max($window['w'], 0.0001);
        $wh = max($window['h'], 0.0001);

        return [
            'x' => self::clamp01(($rect['x'] - $window['x']) / $ww),
            'y' => self::clamp01(($rect['y'] - $window['y']) / $wh),
            'w' => min(1.0, max(0.0, $rect['w'] / $ww)),
            'h' => min(1.0, max(0.0, $rect['h'] / $wh)),
        ];
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}  $window
     */
    public static function backgroundStyle(string $url, array $window): string
    {
        if ($url === '') {
            return '';
        }

        $sizeX = 100 / max($window['w'], 0.02);
        $sizeY = 100 / max($window['h'], 0.02);
        $posX = $window['w'] < 1 ? ($window['x'] / (1 - $window['w'])) * 100 : 0;
        $posY = $window['h'] < 1 ? ($window['y'] / (1 - $window['h'])) * 100 : 0;

        return sprintf(
            'background-image:url(%s);background-size:%.2f%% %.2f%%;background-position:%.2f%% %.2f%%;background-repeat:no-repeat;',
            $url,
            $sizeX,
            $sizeY,
            $posX,
            $posY,
        );
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}  $window
     */
    public static function trueAspectRatio(array $window, ?Screenshot $shot): float
    {
        [$imgW, $imgH] = self::imageSize($shot);

        return ($window['w'] * $imgW) / max($window['h'] * $imgH, 1);
    }

    /**
     * @return array{0: float, 1: float}
     */
    protected static function imageSize(?Screenshot $shot): array
    {
        $imgW = (float) ($shot?->width ?: 0);
        $imgH = (float) ($shot?->height ?: 0);

        if ($imgW <= 0 || $imgH <= 0) {
            return [1280.0, 800.0];
        }

        return [$imgW, $imgH];
    }

    protected static function clamp01(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }
}
