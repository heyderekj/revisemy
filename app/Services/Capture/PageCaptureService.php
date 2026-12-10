<?php

namespace App\Services\Capture;

use App\Models\Review;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PageCaptureService
{
    public const MAX_SNAPSHOT_BYTES = 2 * 1024 * 1024;

    public function enabled(): bool
    {
        return $this->driver()?->enabled() ?? false;
    }

    /**
     * Website capture: one shot per configured viewport (desktop, mobile,
     * tablet), plus the rendered DOM as hidden AI context.
     *
     * The DOM and element maps come from the same settled page load as the
     * pixels when the driver can do that; otherwise the DOM is a separate,
     * equally settled load, and its embedded element map is given to the
     * desktop shot.
     *
     * @return array{shots: list<array{binary: string, meta: array<string, mixed>, elements?: array<string, mixed>|null, html?: string|null}>, dom: string|null}
     */
    public function capturePage(string $url, ?Review $parent = null, ?array $sizes = null): array
    {
        $viewports = $this->viewports($sizes);
        if ($parent && ! $parent->isExpired()) {
            // The last pass's shots of this same page: one page_url, or the
            // page each shot names when it captured several.
            $profiles = $parent->screenshots
                ->filter(fn ($shot) => ($shot->meta['page_url'] ?? $parent->page_url) === $url)
                ->pluck('meta.capture_profile')
                ->filter(fn ($profile) => is_array($profile) && self::isSize($profile, $sizes))
                ->unique('label')
                ->values()->all();
            $viewports = $profiles ?: $viewports;
        }
        $shots = $this->requireDriver()->captureUrl($url, $viewports);

        $dom = null;
        $attempted = collect($shots)->contains(fn (array $shot) => array_key_exists('html', $shot));
        if (! $attempted && $shots !== []) {
            $fallback = $this->captureDom($url);

            if ($fallback !== null) {
                [$shots[0]['html'], $elements] = self::extractEmbeddedElements($fallback);
                $shots[0]['meta']['preview_source'] = 'separate_load';

                if ($elements !== null && $shots !== [] && empty($shots[0]['elements'])) {
                    $shots[0]['elements'] = $elements;
                    $shots[0]['meta']['elements_source'] = 'separate_load';
                }
            }
        }

        foreach ($shots as &$shot) {
            $html = $shot['html'] ?? null;
            $usable = is_string($html) && trim($html) !== '' && strlen($html) <= self::MAX_SNAPSHOT_BYTES;
            if ($usable) {
                $dom ??= $html;
            }

            if ($usable && ($shot['meta']['origin'] ?? null) !== 'capture_failed') {
                $shot['meta']['preview_source'] ??= 'same_load';
            } else {
                $shot['meta']['preview_source'] = 'unavailable';
                unset($shot['html']);
            }
        }
        unset($shot);

        if ($dom !== null) {
            // The settle script's own style tags are capture plumbing, not page.
            $dom = (string) preg_replace('#<style data-rm-capture[^>]*>.*?</style>#s', '', $dom);
        }

        return ['shots' => array_values($shots), 'dom' => $dom];
    }

    /**
     * @return list<array{binary: string, meta: array<string, mixed>, elements?: array<string, mixed>|null}>
     */
    public function captureUrl(string $url): array
    {
        return $this->capturePage($url)['shots'];
    }

    /**
     * Pull the element map the settle script embedded as a JSON script tag
     * out of a rendered DOM, returning the DOM without it.
     *
     * @return array{0: string, 1: array<string, mixed>|null}
     */
    public static function extractEmbeddedElements(string $html): array
    {
        $pattern = '#<script[^>]*id="__rm-elements"[^>]*>(.*?)</script>#s';

        if (! preg_match($pattern, $html, $matches)) {
            return [$html, null];
        }

        $elements = json_decode($matches[1], true);

        return [
            (string) preg_replace($pattern, '', $html, 1),
            is_array($elements) ? $elements : null,
        ];
    }

    /**
     * Email/HTML capture: a single ~600px-wide frame, how clients render it.
     *
     * @return list<array{binary: string, meta: array<string, mixed>}>
     */
    public function captureHtml(string $html): array
    {
        return $this->requireDriver()->captureHtml($html, [
            ['width' => 600, 'height' => 800, 'label' => 'email-600', 'dpr' => null, 'mobile' => false],
        ]);
    }

    /**
     * Best-effort rendered-DOM snapshot for AI context; null when the driver
     * is missing, unconfigured for content, or the fetch fails. Never blocks
     * review creation.
     */
    public function captureDom(string $url): ?string
    {
        try {
            return $this->driver()?->captureDom($url);
        } catch (\Throwable $e) {
            Log::warning('DOM capture failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** The sizes an agent can ask for, by the name people use for them. */
    public const SIZES = ['desktop', 'tablet', 'phone'];

    /**
     * Whether a viewport is one of the asked-for sizes (all when null). A
     * viewport's size is its device: desktop, tablet or phone.
     *
     * @param  array<string, mixed>  $viewport
     * @param  list<string>|null  $sizes
     */
    public static function isSize(array $viewport, ?array $sizes): bool
    {
        if ($sizes === null || $sizes === []) {
            return true;
        }

        $device = (string) ($viewport['device'] ?? (($viewport['mobile'] ?? false) ? 'phone' : 'desktop'));

        return in_array($device, $sizes, true);
    }

    /**
     * Configured viewports, each [width, height] plus optional 'dpr',
     * 'mobile' (touch, mobile user agent, isMobile) and 'device' keys.
     * With $sizes, only those sizes, in the configured order.
     *
     * @param  list<string>|null  $sizes
     * @return list<array{width: int, height: int, label: string, dpr: int|null, mobile: bool, device: string}>
     */
    public function viewports(?array $sizes = null): array
    {
        $configured = (array) config('revisemy.capture.viewports', [
            'desktop' => [1280, 800, 'dpr' => 2],
            'mobile' => [375, 812, 'dpr' => 2, 'mobile' => true],
        ]);

        $viewports = [];
        foreach ($configured as $label => $viewport) {
            $width = (int) ($viewport[0] ?? $viewport['width'] ?? 0);
            $height = (int) ($viewport[1] ?? $viewport['height'] ?? 0);

            if ($width < 1 || $height < 1) {
                continue;
            }

            $mobile = (bool) ($viewport['mobile'] ?? false);

            $viewports[] = CaptureProfile::viewport([
                'width' => $width,
                'height' => $height,
                'label' => $label.'-'.$width,
                'dpr' => isset($viewport['dpr']) ? max(1, (int) $viewport['dpr']) : max(1, (int) config('revisemy.capture.url_device_scale_factor', 1)),
                'mobile' => $mobile,
                'device' => (string) ($viewport['device'] ?? ($mobile ? 'phone' : 'desktop')),
            ]);
        }

        return array_values(array_filter($viewports, fn (array $viewport) => self::isSize($viewport, $sizes)));
    }

    protected function requireDriver(): CaptureDriver
    {
        $driver = $this->driver();

        if (! $driver || ! $driver->enabled()) {
            throw ValidationException::withMessages([
                'capture' => '[capture_not_configured] Server-side capture is off. Set REVISEMY_CAPTURE_DRIVER=hosted plus REVISEMY_CAPTURE_ENDPOINT/KEY (Browserless) on Cloud, or browsershot locally. Fallback: call create_review with images as desktop, mobile and tablet data URLs instead of capture_url.',
            ]);
        }

        return $driver;
    }

    protected function driver(): ?CaptureDriver
    {
        return match (config('revisemy.capture.driver')) {
            'hosted' => app(HostedCaptureDriver::class),
            'browsershot' => app(BrowsershotCaptureDriver::class),
            default => null,
        };
    }
}
