<?php

namespace App\Services\Capture;

use App\Services\ScreenshotStorage;
use App\Support\ToolProgress;
use Illuminate\Http\Client\Batch;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Default capture driver: a Browserless-compatible hosted screenshot API.
 * Laravel Cloud app containers ship no Chrome, so rendering happens over a
 * plain HTTPS POST.
 *
 * URL captures prefer Browserless /function: one page session settles the
 * page, waits for the network to go quiet, takes the screenshot, its rail
 * thumbnail and a vision-sized copy, and reads the element map and DOM, so all of them describe
 * exactly the same frame. It measures the page first, so it can shoot at the
 * viewport's full DPR within a pixel budget. Hosts without /function fall back
 * to /screenshot (bytes only, wide viewports at 1×) plus a separate, equally
 * settled /content load.
 */
class HostedCaptureDriver implements CaptureDriver
{
    /**
     * Tallest shot in device pixels. Chrome's screenshot surface tops out at
     * 16,384px; past it, full-page captures repeat or blank out.
     */
    public const MAX_SHOT_HEIGHT = 16_000;

    /**
     * Widest shot in device pixels: WebP holds at most 16,383px a side, and a
     * page that scrolls sideways can measure wider than its viewport.
     */
    public const MAX_SHOT_WIDTH = 16_000;

    /**
     * Tallest full-page shot in device pixels. Past MAX_SHOT_HEIGHT the page
     * is shot in bands and joined on a canvas (Chrome's canvas holds 32,767px
     * a side) into a JPEG at STITCH_JPEG_QUALITY, so a long page keeps its
     * DPR instead of being scaled down to Chrome's screenshot height.
     */
    public const MAX_STITCHED_HEIGHT = 32_000;

    public const STITCH_JPEG_QUALITY = 0.92;

    /**
     * Shots up to this many pixels stay lossless PNG, which covers one
     * 1440x900 screen at 2x. Past it, WebP at
     * WEBP_QUALITY keeps text crisp at a fraction of the bytes, so a long
     * page keeps its density instead of being scaled down to fit the cap.
     */
    public const PNG_MAX_PIXELS = 6_000_000;

    public const WEBP_QUALITY = 92;

    /**
     * Crop slices: the whole page at no more than 1x, cut into pieces small
     * enough for PHP to decode (MarkCrop reads 4MP at most), so a mark
     * anywhere on a long page gets a picture.
     */
    public const SLICE_PIXELS = 4_000_000;

    public const MAX_SLICES = 8;

    /**
     * Time for the main shot, thumbnail, vision copy and slices, and their
     * encoding, in /function (ms).
     */
    protected const SHOOT_BUDGET_MS = 16_000;

    /**
     * Longest /function waits for network idle after the settle (ms). The
     * settle's own load gate has already waited for what's on screen.
     */
    protected const IDLE_BUDGET_MS = 3_000;

    /**
     * Longest /function waits for the network after the page's DOM is in
     * (ms). A page that streams video or holds a socket open never goes
     * quiet, and would otherwise hold the navigation for its whole timeout.
     */
    protected const NAV_QUIET_MS = 10_000;

    /** The same wait on the lighter second try of a size that failed. */
    protected const LEAN_NAV_QUIET_MS = 3_000;

    /**
     * The floor shot: the whole page at 1x or less, as a JPEG, taken before
     * the sharp one. It is what a session sends back when the sharp shot
     * doesn't finish in time, and what the thumbnail, vision copy and crop
     * slices are cut from.
     */
    protected const FLOOR_PIXELS = 16_000_000;

    protected const FLOOR_JPEG_QUALITY = 85;

    /**
     * What each budget may be cut to when the plan's session cap is shorter
     * than they add up to, in the order they give way (ms).
     */
    protected const BUDGET_FLOORS = [
        'sweepMs' => 10_000,
        'loadMs' => 3_000,
        'idleMs' => 1_000,
        'shootMs' => 8_000,
    ];

    /**
     * Runs inside Browserless /function (Puppeteer). Kept free of PHP
     * interpolation; every value arrives through `context`.
     */
    protected const FUNCTION_CODE = <<<'JS'
export default async function ({ page, context }) {
  // Everything before the shots must be done by stopAt, so the session
  // always ends with a picture rather than being cut off mid-settle.
  const started = Date.now();
  const stopAt = started + context.sessionMs - context.reserveMs;
  const left = () => Math.max(0, stopAt - Date.now());
  // The session is cut off at sessionMs with nothing sent back, so the
  // reply has to be on its way by endAt whatever state the shots are in.
  const endAt = started + context.sessionMs - context.headroomMs;
  const remaining = () => Math.max(0, endAt - Date.now());
  // A promise's value, or undefined once ms have passed. The work it stands
  // for isn't cancelled; whoever asked just stops waiting on it.
  const within = (promise, ms) => new Promise((resolve, reject) => {
    const timer = setTimeout(() => resolve(undefined), Math.max(0, ms));
    Promise.resolve(promise).then(
      (value) => { clearTimeout(timer); resolve(value); },
      (error) => { clearTimeout(timer); reject(error); },
    );
  });
  // How long each phase took (ms), so the waits can be tuned from real pages.
  const timings = {};
  let since = Date.now();
  const timed = (key) => {
    timings[key] = Date.now() - since;
    since = Date.now();
  };

  let userAgent = context.userAgent;
  if (userAgent && !context.viewport.isMobile) {
    // Desktop reads as the Chrome it is, minus "Headless", at the version
    // this browser really runs so its client hints agree.
    const own = await page.browser().userAgent().catch(() => '');
    const major = (own.match(/Chrome\/(\d+)/) || [])[1];
    if (major) {
      userAgent = userAgent.replace(/Chrome\/[\d.]+/, 'Chrome/' + major + '.0.0.0');
    }
  }
  if (userAgent) {
    await page.setUserAgent(userAgent);
  }
  // The layout viewport this capture names. Browserless gives every page its
  // own 800x600 default, and on some sessions that comes back after
  // setViewport (seen after navigation): the page then measures, settles
  // and maps its elements at 800 while the shot is laid out at the width
  // asked for, so the right side is cropped and every box sits off its
  // element. Check the width the page's media queries see, and apply the
  // viewport again until it holds. Not innerWidth: a phone or tablet
  // zooms out to fit a page that overflows sideways, which grows
  // innerWidth while the layout keeps the width asked for.
  const want = context.viewport;
  let viewportFixes = 0;
  const layout = () => page.evaluate((w, h) => ({
    width: matchMedia('(width: ' + w + 'px)').matches ? w : Math.round(window.innerWidth),
    height: matchMedia('(height: ' + h + 'px)').matches ? h : Math.round(window.innerHeight),
  }), want.width, want.height).catch(() => null);
  const ensureViewport = async () => {
    for (let attempt = 0; attempt < 3; attempt++) {
      const seen = await layout();
      if (!seen || (seen.width === want.width && seen.height === want.height)) {
        return seen;
      }
      viewportFixes++;
      if (attempt === 0) {
        await page.setViewport({ ...want });
      } else {
        // Puppeteer's own session can lose to another override on the
        // page; a fresh session's override is the latest, so it holds.
        // Sent the way Puppeteer sends it, so the two never disagree.
        const cdp = await page.createCDPSession();
        await cdp.send('Emulation.setDeviceMetricsOverride', {
          width: want.width,
          height: want.height,
          deviceScaleFactor: want.deviceScaleFactor || 1,
          mobile: !!want.isMobile,
          screenOrientation: want.isLandscape
            ? { angle: 90, type: 'landscapePrimary' }
            : { angle: 0, type: 'portraitPrimary' },
        }).catch(() => {});
      }
      await page.evaluate(() => new Promise((resolve) => {
        requestAnimationFrame(() => requestAnimationFrame(resolve));
        setTimeout(resolve, 1000);
      })).catch(() => {});
    }
    return layout();
  };
  await page.setViewport(want);
  await page.evaluateOnNewDocument(context.listen).catch(() => {});
  await page.evaluateOnNewDocument(context.gate).catch(() => {});
  timed('setup');
  // The page's own answer, kept here because the wait below can end before
  // goto() hands its response back.
  let httpStatus = null;
  page.on('response', (response) => {
    try {
      if (response.request().isNavigationRequest() && response.frame() === page.mainFrame()) {
        httpStatus = response.status();
      }
    } catch (e) {}
  });
  // A page that never goes quiet still has something to shoot. Once its DOM
  // is in, the wait for the network (waitUntil) gets navQuietMs and no more:
  // a video wall or an open socket would otherwise hold the navigation for
  // its whole timeout, and the settle's own gates wait for what is on screen.
  const parsed = new Promise((resolve) => page.once('domcontentloaded', resolve));
  const arrived = page.goto(context.url, { waitUntil: context.waitUntil, timeout: context.timeout }).catch((e) => {
    if (!e || e.name !== 'TimeoutError') {
      throw e;
    }
  });
  await Promise.race([arrived, parsed.then(() => new Promise((resolve) => setTimeout(resolve, context.navQuietMs)))]);
  arrived.catch(() => {});
  timed('goto');
  await ensureViewport();
  // waitMs is the most to wait for the network to go quiet after load, not
  // a fixed pause: the settle's own gates wait for what is on screen.
  if (context.waitMs > 0) {
    await page.waitForNetworkIdle({ idleTime: 250, timeout: Math.min(context.waitMs, left()), concurrency: 0 }).catch(() => {});
    timed('wait');
  }
  // The settle stops itself at its limit; a page whose main thread is stuck
  // can't, so nothing here waits on it past that limit either.
  const settleMs = Math.max(1000, left() - context.idleMs - context.againMs);
  await within(page.evaluate('(' + context.settle + ')(' + settleMs + ')').catch(() => {}), settleMs + 1500);
  timed('settle');

  // The sweep and the load gate start fetches the first load never made.
  // Let them land and, if any did, bring the page to rest once more. Pages
  // with an open chat or analytics socket never go idle, so this is short.
  const idleMs = Math.min(context.idleMs, Math.max(0, left() - context.againMs));
  if (idleMs > 0) {
    const finished = () => within(page.evaluate(() => performance.getEntriesByType('resource').length).catch(() => 0), 2000);
    const before = await finished();
    await page.waitForNetworkIdle({ idleTime: 300, timeout: idleMs, concurrency: 2 }).catch(() => {});
    timed('idle');
    if ((await finished()) !== before && left() > 500) {
      await within(page.evaluate((ms) => (window.__rmSettleAgain ? window.__rmSettleAgain(ms) : null), left()).catch(() => {}), left() + 1500);
      timed('again');
    }
  }

  // The viewport must still be the one asked for before anything is read. If
  // it had slipped, the settle measured the wrong layout: put it back and
  // settle once more, which maps the elements again at the right width.
  const fixesBefore = viewportFixes;
  const seen = await ensureViewport();
  if (viewportFixes > fixesBefore && left() > 500) {
    await within(page.evaluate((ms) => (window.__rmSettleAgain ? window.__rmSettleAgain(ms) : null), Math.max(1000, left())).catch(() => {}), Math.max(1000, left()) + 1500);
    timed('refit');
  }

  // The whole document at the viewport's DPR, scaled down only as far as the
  // pixel budget and Chrome's screenshot size need. Past PNG_MAX_PIXELS it is
  // WebP, which holds the density in far fewer bytes; only a shot still over
  // the storage cap is scaled down further.
  // Measured without the bottom bars the settle placed at the page's end,
  // whose own overflow would otherwise add a blank strip under the footer.
  const doc = await within(page.evaluate(() => {
    const bars = Array.from(document.querySelectorAll('[data-rm-fixed="bottom"]'));
    const shown = bars.map((el) => [el.style.getPropertyValue('display'), el.style.getPropertyPriority('display')]);
    bars.forEach((el) => el.style.setProperty('display', 'none', 'important'));
    const size = {
      width: Math.max(document.documentElement.scrollWidth, document.body ? document.body.scrollWidth : 0, window.innerWidth),
      height: Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0, window.innerHeight),
    };
    bars.forEach((el, i) => (shown[i][0] ? el.style.setProperty('display', shown[i][0], shown[i][1]) : el.style.removeProperty('display')));
    return size;
  }).catch(() => null), 5000) || { width: want.width, height: want.height };
  const dpr = context.viewport.deviceScaleFactor || 1;
  // Desktop is exactly the viewport: a visitor sees that width, and a page
  // that spills a little past it (an off-canvas menu, a 100vw row) would
  // otherwise add an empty strip down the right. A phone or tablet shows
  // the whole zoomed-out width, as the device does. Never narrower than
  // the viewport, which would cut off the right side.
  const width = want.isMobile ? Math.max(doc.width, want.width) : want.width;
  const height = context.fullPage ? doc.height : context.viewport.height;
  const state = await within(page.evaluate(() => ({
    elements: window.__rmElements || null,
    stable: window.__rmSettleStable === true,
    loaded: window.__rmLoadComplete === true,
    incomplete: window.__rmIncomplete || 0,
    quality: window.__rmQuality || {},
    timings: window.__rmTimings || {},
  })).catch(() => null), 5000) || { elements: null, stable: false, loaded: false, incomplete: 0, quality: {}, timings: {} };
  const snapshot = context.withHtml ? await within(page.evaluate(() => ({
    html: (document.doctype ? new XMLSerializer().serializeToString(document.doctype) : '') + document.documentElement.outerHTML,
    base: document.baseURI,
  })).catch(() => null), 5000) || null : null;
  timed('read');

  // Everything is read, so the page can be brought to a stop for its
  // pictures. A page that animates forever (a video wall, a scene drawn
  // every frame, a marquee) keeps its main thread busy, and a full-page
  // screenshot also resizes the window under it, which sets its resize
  // handlers and canvases to work at the size of the whole page. Each shot
  // of such a page takes seconds instead of a fraction of one. So: hold its
  // videos on the frame they show, hold its animation frames, and keep the
  // screenshot's own resize from reaching it. playbackRate, not pause(): a
  // paused video can bring a play button up over itself.
  await within(page.evaluate(() => {
    for (const video of document.querySelectorAll('video')) {
      try {
        video.playbackRate = 0;
      } catch (e) {}
    }
    if (window.__rmFrames) {
      window.__rmFrames('stop');
    }
    window.addEventListener('resize', (event) => event.stopImmediatePropagation(), true);
  }).catch(() => {}), 2000);
  timed('quiet');
  const shoot = (type, clip, scale, extra) => page.screenshot({
    type,
    encoding: 'base64',
    captureBeyondViewport: true,
    clip: { x: 0, y: clip.y || 0, width: clip.width, height: clip.height, scale },
    ...extra,
  });
  const pixels = (s) => width * dpr * s * height * dpr * s;

  // The floor shot: the whole page at 1x or less, as a JPEG. It is cheap,
  // it comes first, and once it is in hand this session has a picture to
  // send back whatever the sharper shot below does. The rail thumbnail,
  // the vision copy and the crop slices are all 1x or less too, so they are
  // cut from it on a canvas instead of drawing the page again for each.
  const floorScale = Math.min(
    1 / dpr,
    context.maxHeight / (height * dpr),
    context.maxWidth / (width * dpr),
    Math.sqrt(context.floorPixels / (width * height)) / dpr,
  );
  const floorStarted = Date.now();
  const floorImage = await within(shoot('jpeg', { width, height }, floorScale, { quality: context.floorQuality }), remaining());
  if (!floorImage) {
    throw new Error('The page could not be drawn before the session ended.');
  }
  const floorMs = Date.now() - floorStarted;
  timed('floor');

  // The sharp shot's scale: the viewport's DPR, scaled down only as far as
  // the pixel budget and the tallest image need.
  const tallest = context.fullPage ? Math.max(context.maxHeight, context.stitchHeight || 0) : context.maxHeight;
  let scale = Math.min(1, Math.sqrt(context.maxPixels / pixels(1)), tallest / (height * dpr), context.maxWidth / (width * dpr));

  // Floor pixels per CSS px, and what to cut from the floor shot. Each
  // piece names the CSS rows it covers and the pixels it gets per CSS px.
  const k = dpr * floorScale;
  const pieces = [];
  if (context.thumbWidth > 0) {
    // The rail thumbnail: the top of the page, already small, so the app
    // never decodes a tall capture to make one.
    pieces.push({ key: 'thumb', top: 0, tall: Math.min(height, Math.ceil(width * 1.25)), out: Math.min(k, context.thumbWidth / width), quality: 0.75 });
  }
  // The vision copy: the top of the page at no more than 1x, small enough
  // that a vision model reads it as sent. Regions found on it map back to
  // the full shot through crop, the share of the shot's height it covers.
  const visionHeight = context.visionEdge > 0 ? Math.min(height, Math.max(context.viewport.height, context.visionEdge)) : 0;
  if (visionHeight > 0) {
    const fit = Math.min(1, context.visionEdge / Math.max(width, visionHeight), Math.sqrt(context.visionPixels / (width * visionHeight)));
    pieces.push({ key: 'vision', top: 0, tall: visionHeight, out: Math.min(k, fit), quality: 0.8 });
  }
  // Crop slices: the whole page top to bottom at no more than 1x, in pieces
  // PHP can decode, so a crop for a mark far down a long page has a source.
  // Only needed when the main shot is too big to decode itself.
  const sliced = [];
  if (context.slicePixels > 0 && pixels(scale) > context.slicePixels) {
    const sliceHeight = Math.max(
      Math.min(Math.max(Math.floor(context.slicePixels / width), 1600), 4000),
      Math.ceil(height / context.maxSlices),
    );
    const fit = Math.min(1, Math.sqrt(context.slicePixels / (width * sliceHeight)));
    for (let top = 0; top < height && sliced.length < context.maxSlices; top += sliceHeight) {
      const piece = { key: 'slice' + sliced.length, top, tall: Math.min(sliceHeight, height - top), out: Math.min(k, fit), quality: 0.82 };
      sliced.push(piece);
      pieces.push(piece);
    }
  }
  const cut = async () => {
    const sheet = await page.browser().newPage();
    try {
      return await sheet.evaluate(async (image, pieces, k, width) => {
        const source = await createImageBitmap(await (await fetch('data:image/jpeg;base64,' + image)).blob());
        const made = {};
        for (const piece of pieces) {
          const y = Math.min(source.height - 1, Math.round(piece.top * k));
          const rows = Math.max(1, Math.min(source.height - y, Math.round(piece.tall * k)));
          const canvas = document.createElement('canvas');
          canvas.width = Math.max(1, Math.round(width * piece.out));
          canvas.height = Math.max(1, Math.round(piece.tall * piece.out));
          const ctx = canvas.getContext('2d');
          ctx.imageSmoothingQuality = 'high';
          ctx.drawImage(source, 0, y, source.width, rows, 0, 0, canvas.width, canvas.height);
          const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', piece.quality));
          made[piece.key] = blob ? await new Promise((done) => {
            const reader = new FileReader();
            reader.onload = () => done(String(reader.result).split(',')[1] || null);
            reader.onerror = () => done(null);
            reader.readAsDataURL(blob);
          }) : null;
        }
        source.close();
        return made;
      }, floorImage, pieces, k, width);
    } finally {
      await sheet.close().catch(() => {});
    }
  };
  // Never more than half of what is left: the sharp shot needs the rest.
  const made = pieces.length > 0
    ? await within(cut().catch(() => null), Math.min(context.shootMs, remaining() / 2)) || {}
    : {};
  const thumb = made.thumb || null;
  const vision = made.vision ? { image: made.vision, crop: visionHeight / height } : null;
  const slices = sliced
    .filter((piece) => made[piece.key])
    .map((piece) => ({ image: made[piece.key], top: piece.top, height: piece.tall }));
  timed('cut');

  const single = async (s) => {
    if (pixels(s) <= context.pngMaxPixels) {
      const png = await shoot('png', { width, height }, s, {});
      if (png.length * 0.75 <= context.maxBytes) {
        return { image: png, format: 'png', scale: s };
      }
    }
    try {
      return { image: await shoot('webp', { width, height }, s, { quality: context.webpQuality }), format: 'webp', scale: s };
    } catch (e) {
      return { image: await shoot('png', { width, height }, s, {}), format: 'png', scale: s };
    }
  };
  // Chrome draws one screenshot at most maxHeight device px tall, and WebP
  // holds no more. A page taller than that at its DPR is shot in lossless
  // bands and joined on a canvas into one JPEG, up to stitchHeight, so a
  // long page (and a phone, whose pages run longest) keeps its density
  // instead of shrinking to fit. Any failure falls back to one shot.
  const stitch = async (s) => {
    const k = dpr * s;
    const band = Math.max(1, Math.floor(context.maxHeight / k));
    const parts = [];
    for (let top = 0; top < height; top += band) {
      const tall = Math.min(band, height - top);
      parts.push({ top, tall, png: await shoot('png', { y: top, width, height: tall }, s, {}) });
    }
    const joining = Date.now();
    const sheet = await page.browser().newPage();
    try {
      return await sheet.evaluate(async (parts, w, h, k, q) => {
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, w, h);
        for (const part of parts) {
          const bitmap = await createImageBitmap(await (await fetch('data:image/png;base64,' + part.png)).blob());
          const y = Math.round(part.top * k);
          ctx.drawImage(bitmap, 0, y, w, Math.min(h, Math.round((part.top + part.tall) * k)) - y);
          bitmap.close();
        }
        const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', q));
        if (!blob) {
          throw new Error('canvas encode failed');
        }
        const bytes = new Uint8Array(await blob.arrayBuffer());
        let binary = '';
        for (let i = 0; i < bytes.length; i += 0x8000) {
          binary += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
        }
        return btoa(binary);
      }, parts, Math.round(width * k), Math.round(height * k), k, context.jpegQuality);
    } finally {
      await sheet.close().catch(() => {});
      timings.join = Date.now() - joining;
    }
  };
  let stitchError = null;
  const encode = async (s) => {
    if (height * dpr * s > context.maxHeight + 0.5) {
      if (!stitchError) {
        try {
          return { image: await stitch(s), format: 'jpeg', scale: s };
        } catch (e) {
          stitchError = String(e && e.message || e).slice(0, 200);
        }
      }
      s = Math.min(s, context.maxHeight / (height * dpr));
    }
    return single(s);
  };

  // The sharp shot, in the time that is left. The floor shot says how fast
  // this page draws; a sharp shot that wouldn't fit is scaled down until it
  // does, and one that would be no sharper than the floor isn't taken. If
  // it still isn't back in time, or fails, the floor shot is the picture:
  // a softer capture, never a missing one.
  let shot = null;
  let degraded = null;
  if (context.lean) {
    degraded = 'retry';
  } else {
    const perPixel = floorMs / Math.max(1, width * height * k * k);
    const needs = (s) => perPixel * pixels(s) * (height * dpr * s > context.maxHeight + 0.5 ? 2 : 1.5) + 1500;
    const spare = remaining() - 1500;
    if (needs(scale) > spare) {
      scale = Math.min(scale, Math.sqrt(Math.max(0, spare - 1500) / (perPixel * pixels(1) * 2)));
      degraded = 'time';
    }
    if (degraded !== 'time' || scale * dpr > k * 1.15) {
      const sharp = (async () => {
        let best = await encode(scale);
        while (best.image.length * 0.75 > context.maxBytes && best.scale > 0.25) {
          best = await encode(best.scale * 0.85);
        }
        return best;
      })();
      try {
        shot = await within(sharp, remaining() - 500) || null;
        degraded = shot ? degraded : 'time';
      } catch (e) {
        degraded = 'error';
      }
      sharp.catch(() => {});
    }
  }
  if (!shot) {
    shot = { image: floorImage, format: 'jpeg', scale: floorScale };
  }
  scale = shot.scale;
  const image = shot.image;
  timed('main');

  // The settle's own phases, inside 'settle' and 'again' above.
  for (const [key, ms] of Object.entries(state.timings)) {
    timings['settle_' + key] = ms;
  }

  return {
    data: {
      image,
      format: shot.format,
      stitchError,
      degraded,
      css: { width, height },
      thumb,
      vision,
      slices,
      scale,
      html: snapshot && snapshot.html.length <= context.maxHtml ? snapshot.html : null,
      snapshotBase: snapshot?.base ?? null,
      elements: context.collectElements ? state.elements : null,
      stable: state.stable,
      loaded: state.loaded,
      incomplete: state.incomplete,
      quality: state.quality,
      httpStatus,
      browser: await within(page.browser().version().catch(() => null), 1000) || null,
      timings,
      layout: seen || null,
      viewportFixes,
    },
    type: 'application/json',
  };
}
JS;

    public function enabled(): bool
    {
        return (string) config('revisemy.capture.endpoint') !== '';
    }

    public function captureUrl(string $url, array $viewports): array
    {
        if ($this->functionEndpoint() !== null) {
            try {
                return $this->captureUrlVia('function', $url, $viewports);
            } catch (FunctionUnavailable) {
                // Logged where it was turned down; /screenshot does the lot.
            }
        }

        return $this->captureUrlVia('screenshot', $url, $viewports);
    }

    /**
     * Capture through one path only, never falling back: 'function' or
     * 'screenshot'. revisemy:probe-capture uses it to show what each path
     * does with a page.
     *
     * @param  list<array{width: int, height: int, label: string, dpr: int|null, mobile: bool, device?: string}>  $viewports
     * @return list<array{binary: string, meta: array<string, mixed>, elements?: array<string, mixed>|null, html?: string|null, thumb?: string|null, vision?: array{binary: string, crop: float}|null}>
     *
     * @throws FunctionUnavailable when /function is missing or turns the request down
     */
    public function captureUrlVia(string $path, string $url, array $viewports): array
    {
        $viewports = array_map(CaptureProfile::viewport(...), $viewports);
        $settings = $viewports[0]['settings'] ?? CaptureProfile::settings();
        $fullPage = $settings['full_page'];
        $sweep = $fullPage && $settings['scroll_page'];
        $baseMeta = ['origin' => 'capture', 'page_url' => $url];

        if ($path !== 'function') {
            return $this->captureMeasuredScreenshots($url, $viewports, $baseMeta, $fullPage, $sweep);
        }

        $endpoint = $this->functionEndpoint() ?? throw new FunctionUnavailable(0, 'no /function endpoint is configured');
        $requests = [];

        foreach ($viewports as $viewport) {
            $requests[$viewport['label']] = $this->functionRequest($endpoint, $url, $viewport, $fullPage, $sweep, withHtml: true);
        }

        ToolProgress::report('Capturing '.ToolProgress::viewports(array_keys($requests)), 'shoot');
        $replies = $this->sendAll($requests);
        $shots = [];
        $missed = [];

        // One reply at a time, each dropped once decoded: three tall pages'
        // worth of base64 never sits in memory beside its decoded copy.
        foreach ($viewports as $viewport) {
            $label = $viewport['label'];
            $reply = $replies[$label];
            try {
                if ($reply['response'] === null) {
                    throw ValidationException::withMessages(['capture' => $this->unreachableMessage($label)]);
                }

                $shots[$label] = $this->functionShot($reply['response'], $viewport, $requests[$label]['dpr'], $baseMeta, $reply['ms']);
            } catch (ValidationException $e) {
                $missed[$label] = ['viewport' => $viewport, 'reason' => $e->validator->errors()->first('capture')];
            }
            unset($replies[$label]);
        }

        if ($missed !== []) {
            $shots += $this->captureAgain($endpoint, $url, $missed, $baseMeta, $fullPage);
        }

        return CaptureQuality::requireSuccessfulShot(array_map(fn (array $viewport) => $shots[$viewport['label']], $viewports));
    }

    /**
     * A size whose session came back with no picture (cut off, crashed, the
     * host busy) is tried again rather than left out. First a lighter
     * /function session: no scroll sweep, 1x, the shortest waits. Then
     * /screenshot, the host's own simplest path. Only a size all three turn
     * down is marked failed, with the first reason.
     *
     * @param  array<string, array{viewport: array<string, mixed>, reason: string}>  $missed  keyed by viewport label
     * @param  array<string, mixed>  $baseMeta
     * @return array<string, array<string, mixed>> shots keyed by viewport label
     */
    protected function captureAgain(string $endpoint, string $url, array $missed, array $baseMeta, bool $fullPage): array
    {
        $shots = [];
        $requests = [];

        foreach ($missed as $label => $miss) {
            Log::warning('Hosted capture: no picture from /function, trying a lighter session', ['label' => $label, 'url' => $url, 'reason' => $miss['reason']]);
            $requests[$label] = $this->functionRequest($endpoint, $url, $miss['viewport'], $fullPage, sweep: false, withHtml: true, lean: true);
        }

        ToolProgress::report('Capturing '.ToolProgress::viewports(array_keys($requests)).' again', 'shoot');
        $replies = $this->sendAll($requests);

        foreach ($requests as $label => $request) {
            $reply = $replies[$label];
            try {
                if ($reply['response'] !== null) {
                    $shots[$label] = $this->functionShot($reply['response'], $missed[$label]['viewport'], $request['dpr'], $baseMeta, $reply['ms']);
                    $shots[$label]['meta']['degraded'] = 'retry';
                    unset($missed[$label]);
                }
            } catch (ValidationException|FunctionUnavailable) {
                // Still nothing: /screenshot gets the last word below.
            }
            unset($replies[$label]);
        }

        if ($missed === []) {
            return $shots;
        }

        try {
            $last = $this->captureViaScreenshot(
                ['url' => $url],
                array_column($missed, 'viewport'),
                $baseMeta,
                fullPage: $fullPage,
                sweep: false,
                hideConsent: reset($missed)['viewport']['settings']['hide_consent'] ?? true,
            );
        } catch (ValidationException) {
            $last = [];
        }

        foreach (array_keys($missed) as $index => $label) {
            $shot = $last[$index] ?? null;

            if ($shot !== null && $shot['meta']['origin'] !== 'capture_failed') {
                $shot['meta']['degraded'] = 'retry';
                $shots[$label] = $shot;
            } else {
                $shots[$label] = CaptureQuality::failedShot($baseMeta + CaptureProfile::meta($missed[$label]['viewport'], 'function'), $missed[$label]['reason']);
            }
        }

        return $shots;
    }

    /**
     * /screenshot can't measure a page before shooting it, so the /content
     * load it needs anyway for the DOM runs first: its element map knows the
     * page's height, which lets a wide viewport shoot at its own DPR when the
     * page is short enough. The DOM and map ride on the first shot, so
     * PageCaptureService doesn't load the page a third time.
     *
     * @param  list<array{width: int, height: int, label: string, dpr: int|null, mobile: bool, device?: string}>  $viewports
     * @param  array<string, mixed>  $baseMeta
     * @return list<array{binary: string, meta: array<string, mixed>, elements?: array<string, mixed>|null, html?: string|null}>
     */
    protected function captureMeasuredScreenshots(string $url, array $viewports, array $baseMeta, bool $fullPage, bool $sweep): array
    {
        $html = null;
        $elements = null;

        try {
            $dom = $this->captureDom($url, $viewports[0] ?? null);
        } catch (\Throwable $e) {
            Log::warning('Hosted DOM capture failed', ['url' => $url, 'error' => $e->getMessage()]);
            $dom = null;
        }

        if ($dom !== null) {
            [$html, $elements] = PageCaptureService::extractEmbeddedElements($dom);
        }

        $measured = is_numeric($elements['docHeight'] ?? null) && $fullPage
            ? ['width' => (int) ($elements['viewport']['width'] ?? $this->primaryViewport()['width']), 'height' => (int) $elements['docHeight']]
            : null;

        $shots = $this->captureViaScreenshot(
            ['url' => $url],
            $viewports,
            $baseMeta,
            fullPage: $fullPage,
            sweep: $sweep,
            hideConsent: $viewports[0]['settings']['hide_consent'] ?? true,
            measured: $measured,
        );

        if ($shots !== []) {
            $shots[0]['html'] = $html;
            $shots[0]['meta']['preview_source'] = 'separate_load';

            if ($elements !== null && $shots[0]['meta']['origin'] !== 'capture_failed') {
                $shots[0]['elements'] = $elements;
                $shots[0]['meta']['elements_source'] = 'separate_load';
            }
        }

        return $shots;
    }

    public function captureHtml(string $html, array $viewports): array
    {
        return $this->captureViaScreenshot(['html' => $html], $viewports, ['origin' => 'html'], fullPage: true, sweep: false, hideConsent: false);
    }

    public function captureDom(string $url, ?array $viewport = null): ?string
    {
        $endpoint = (string) config('revisemy.capture.content_endpoint');

        if ($endpoint === '') {
            return null;
        }

        $viewport = CaptureProfile::viewport($viewport ?? $this->primaryViewport());
        $settings = $viewport['settings'];
        $sweep = $settings['full_page'] && $settings['scroll_page'];
        $collect = (bool) config('revisemy.capture.collect_elements', true);
        $budgetMs = CaptureSettleScript::budgetMs($sweep, $collect);
        $response = Http::timeout($this->requestTimeout($budgetMs))->withOptions($this->keepAlive())
            ->post($this->authenticatedUrl($endpoint), [
                'url' => $url,
                'viewport' => [
                    'width' => $viewport['width'],
                    'height' => $viewport['height'],
                    'deviceScaleFactor' => 1,
                ],
                'gotoOptions' => $this->gotoOptions(),
                'waitForTimeout' => $this->waitMs(),
                'waitForFunction' => [
                    'fn' => CaptureSettleScript::functionBody(
                        sweep: $sweep,
                        hideConsent: $settings['hide_consent'],
                        collectElements: $collect,
                        embedElements: $collect,
                        hideChat: $settings['hide_chat'],
                        settings: $settings,
                    ),
                    'timeout' => $budgetMs + CaptureSettleScript::OUTER_HEADROOM_MS,
                ],
            ]);

        if (! $response->successful() || $response->body() === '') {
            Log::warning('Hosted DOM capture failed', ['url' => $url, 'status' => $response->status()]);

            return null;
        }

        return $response->body();
    }

    /**
     * One viewport's Browserless /function request: where it goes, what it
     * sends and how long to wait for it.
     *
     * @param  array{width: int, height: int, label: string, dpr: int|null, mobile: bool, device?: string}  $viewport
     * @return array{endpoint: string, payload: array<string, mixed>, timeout: int, dpr: int}
     */
    protected function functionRequest(string $endpoint, string $url, array $viewport, bool $fullPage, bool $sweep, bool $withHtml, bool $lean = false): array
    {
        $collect = (bool) config('revisemy.capture.collect_elements', true);
        $sweep = $sweep && ! $lean;
        $budget = $this->functionBudget($sweep, $collect, $lean);
        $dpr = $lean ? 1 : ($viewport['dpr'] ?? $this->urlDeviceScaleFactor());

        $context = [
            'url' => $url,
            'viewport' => [
                'width' => $viewport['width'],
                'height' => $viewport['height'],
                'deviceScaleFactor' => $dpr,
                'isMobile' => $viewport['mobile'],
                'hasTouch' => $viewport['mobile'],
            ],
            'userAgent' => $viewport['user_agent'],
            // The second try stops waiting at load: it is after a picture.
            'waitUntil' => $lean ? 'load' : $this->gotoOptions()['waitUntil'],
            'timeout' => $this->gotoOptions()['timeout'],
            'navQuietMs' => $lean ? self::LEAN_NAV_QUIET_MS : self::NAV_QUIET_MS,
            'waitMs' => $this->waitMs(),
            'lean' => $lean,
            'listen' => CaptureSettleScript::errorListener(),
            'gate' => CaptureSettleScript::frameGate(),
            'settle' => CaptureSettleScript::functionBody(
                sweep: $sweep,
                hideConsent: $viewport['settings']['hide_consent'],
                collectElements: $collect,
                hideChat: $viewport['settings']['hide_chat'],
                sweepBudgetMs: $budget['sweepMs'],
                loadBudgetMs: $budget['loadMs'],
                settings: $viewport['settings'],
            ),
            'sessionMs' => $budget['sessionMs'],
            // Kept back from stopAt for the shots and the reply.
            'reserveMs' => $budget['shootMs'] + CaptureSettleScript::OUTER_HEADROOM_MS,
            // The reply is on its way this long before the session is cut off.
            'headroomMs' => CaptureSettleScript::OUTER_HEADROOM_MS,
            'floorPixels' => self::FLOOR_PIXELS,
            'floorQuality' => self::FLOOR_JPEG_QUALITY,
            'idleMs' => $budget['idleMs'],
            'againMs' => CaptureSettleScript::againBudgetMs($collect),
            'shootMs' => $budget['shootMs'],
            'fullPage' => $fullPage,
            'maxPixels' => max(1_000_000, (int) config('revisemy.capture.max_pixels', 41_000_000)),
            'maxHeight' => self::MAX_SHOT_HEIGHT,
            'stitchHeight' => self::MAX_STITCHED_HEIGHT,
            'jpegQuality' => self::STITCH_JPEG_QUALITY,
            'maxWidth' => self::MAX_SHOT_WIDTH,
            'maxBytes' => ScreenshotStorage::MAX_CAPTURE_BYTES,
            'pngMaxPixels' => self::PNG_MAX_PIXELS,
            'webpQuality' => self::WEBP_QUALITY,
            'thumbWidth' => ScreenshotStorage::THUMB_WIDTH,
            'visionEdge' => ScreenshotStorage::VISION_EDGE,
            'visionPixels' => ScreenshotStorage::VISION_PIXELS,
            'slicePixels' => self::SLICE_PIXELS,
            'maxSlices' => self::MAX_SLICES,
            'collectElements' => $collect,
            'withHtml' => $withHtml,
            'maxHtml' => PageCaptureService::MAX_SNAPSHOT_BYTES,
        ];

        // Browserless ends a session at its own timeout, and turns the whole
        // request down when that is over the plan's cap; functionBudget()
        // has already fitted every wait inside it.
        return [
            'endpoint' => $endpoint.(str_contains($endpoint, '?') ? '&' : '?').'timeout='.$budget['sessionMs'],
            'payload' => ['code' => self::FUNCTION_CODE, 'context' => $context],
            'timeout' => $budget['httpTimeout'],
            'dpr' => $dpr,
        ];
    }

    /**
     * 404/405: this host has no /function. 400: Browserless rejected the
     * function payload (bad code, timeout, or plan). Either way /screenshot
     * can still render the page, so the capture falls back instead of failing.
     */
    protected function functionDeclined(Response $response): bool
    {
        return in_array($response->status(), [400, 404, 405], true);
    }

    /**
     * One viewport's shot from its /function reply.
     *
     * @param  array{width: int, height: int, label: string, dpr: int|null, mobile: bool, device?: string}  $viewport
     * @param  array<string, mixed>  $baseMeta
     * @return array{binary: string, meta: array<string, mixed>, elements: array<string, mixed>|null, html: string|null, thumb: string|null, vision: array{binary: string, crop: float}|null}
     *
     * @throws FunctionUnavailable when the host has no /function or turns the request down
     */
    protected function functionShot(Response $response, array $viewport, int $dpr, array $baseMeta, int $captureMs): array
    {
        $label = $viewport['label'];

        if ($this->functionDeclined($response)) {
            Log::info('Hosted capture: /function rejected, falling back to /screenshot', [
                'label' => $label,
                'status' => $response->status(),
                'body' => $this->providerSnippet($response),
            ]);

            throw new FunctionUnavailable($response->status(), $this->providerSnippet($response));
        }

        $data = $response->successful() ? $response->json() : null;

        // The function returns {data, type}. Some Browserless versions send
        // back only `data`; others send the whole wrapper, so unwrap it.
        if (is_array($data) && ! isset($data['image']) && is_array($data['data'] ?? null)) {
            $data = $data['data'];
        }

        $binary = is_array($data) && is_string($data['image'] ?? null) ? base64_decode($data['image'], true) : false;

        if ($binary === false || ! @getimagesizefromstring($binary)) {
            throw ValidationException::withMessages([
                'capture' => $this->failureMessage($label, $response),
            ]);
        }

        $thumb = is_string($data['thumb'] ?? null) ? base64_decode($data['thumb'], true) : false;
        $scale = is_numeric($data['scale'] ?? null) ? min(1.0, max(0.0, (float) $data['scale'])) : 1.0;
        $vision = is_string($data['vision']['image'] ?? null) ? base64_decode($data['vision']['image'], true) : false;
        $crop = is_numeric($data['vision']['crop'] ?? null) ? min(1.0, (float) $data['vision']['crop']) : 0.0;
        $cssHeight = is_numeric($data['css']['height'] ?? null) ? (int) $data['css']['height'] : 0;
        $timings = is_array($data['timings'] ?? null)
            ? array_map('intval', array_filter($data['timings'], 'is_numeric'))
            : [];

        return [
            'binary' => $binary,
            'meta' => $baseMeta + CaptureProfile::meta($viewport, 'function') + [
                // What the pixels hold per CSS px once the budget had its say.
                'dpr' => $scale >= 0.995 ? $dpr : round($dpr * $scale, 2),
                'requested_dpr' => $dpr,
                'capture_ms' => $captureMs,
            ] + CaptureQuality::browserMeta($data)
              + ['incomplete_images' => (int) ($data['incomplete'] ?? 0)]
              + (is_string($data['stitchError'] ?? null) ? ['stitch_error' => mb_substr($data['stitchError'], 0, 200)] : [])
              // Why the pixels are the floor shot's, or softer than asked for:
              // 'time', 'error', or 'retry' on a lighter second try.
              + (in_array($data['degraded'] ?? null, ['time', 'error', 'retry'], true) ? ['degraded' => $data['degraded']] : [])
              + ($timings !== [] ? ['timings' => $timings] : [])
              + (is_array($data['elements'] ?? null) ? ['elements_source' => 'same_load'] : [])
              + (is_numeric($data['css']['width'] ?? null) && $cssHeight > 0
                  ? ['doc_width' => (int) $data['css']['width'], 'doc_height' => $cssHeight]
                  : []),
            'elements' => is_array($data['elements'] ?? null) ? $data['elements'] : null,
            'html' => is_string($data['html'] ?? null) && $data['html'] !== '' ? $data['html'] : null,
            'snapshot_base' => is_string($data['snapshotBase'] ?? null) ? $data['snapshotBase'] : null,
            'thumb' => is_string($thumb) && $thumb !== '' ? $thumb : null,
            'vision' => is_string($vision) && $vision !== '' && $crop > 0 ? ['binary' => $vision, 'crop' => $crop] : null,
            'slices' => $this->decodeSlices($data['slices'] ?? null, $cssHeight),
        ];
    }

    /**
     * Crop slices from the reply, each with the share of the shot's height
     * it starts at and covers. Anything malformed is dropped.
     *
     * @return list<array{binary: string, top: float, height: float}>
     */
    protected function decodeSlices(mixed $slices, int $cssHeight): array
    {
        if (! is_array($slices) || $cssHeight < 1) {
            return [];
        }

        $decoded = [];

        foreach (array_slice($slices, 0, self::MAX_SLICES) as $slice) {
            $binary = is_string($slice['image'] ?? null) ? base64_decode($slice['image'], true) : false;

            if (! is_string($binary) || $binary === '' || ! is_numeric($slice['top'] ?? null) || ! is_numeric($slice['height'] ?? null)) {
                continue;
            }

            $decoded[] = [
                'binary' => $binary,
                'top' => round(max(0.0, min(1.0, (float) $slice['top'] / $cssHeight)), 5),
                'height' => round(max(0.0, min(1.0, (float) $slice['height'] / $cssHeight)), 5),
            ];
        }

        return $decoded;
    }

    /**
     * How long each part of a /function session may take, fitted inside the
     * plan's session cap. When the waits add up to more than the cap, the
     * scroll sweep gives way first, then the load gate, the network-idle
     * wait and the shots, each only down to its floor.
     *
     * @return array{sweepMs: int, loadMs: int, idleMs: int, shootMs: int, sessionMs: int, httpTimeout: int}
     */
    public function functionBudget(bool $sweep, bool $collect, bool $lean = false): array
    {
        $budget = [
            'sweepMs' => $sweep ? CaptureSettleScript::timeoutMs() : 0,
            'loadMs' => CaptureSettleScript::loadTimeoutMs(),
            'idleMs' => min(self::IDLE_BUDGET_MS, CaptureSettleScript::loadTimeoutMs()),
            'shootMs' => self::SHOOT_BUDGET_MS,
        ];

        // The lighter second try starts from the least each wait can be.
        if ($lean) {
            foreach (self::BUDGET_FLOORS as $key => $floor) {
                $budget[$key] = min($budget[$key], $floor);
            }
        }

        // Navigation, settle, network idle, a second settle, then the shots.
        $needed = fn (): int => $this->gotoOptions()['timeout'] + $this->waitMs()
            + CaptureSettleScript::budgetMs($sweep, $collect, $budget['sweepMs'], $budget['loadMs'])
            + $budget['idleMs']
            + CaptureSettleScript::againBudgetMs($collect)
            + $budget['shootMs']
            + CaptureSettleScript::OUTER_HEADROOM_MS;

        $cap = (int) config('revisemy.capture.session_max_ms');
        $over = $cap > 0 ? $needed() - $cap : 0;

        foreach (self::BUDGET_FLOORS as $key => $floor) {
            if ($over <= 0) {
                break;
            }

            $cut = min($over, max(0, $budget[$key] - $floor));
            $budget[$key] -= $cut;
            $over -= $cut;
        }

        $sessionMs = $cap > 0 ? min($needed(), $cap) : $needed();

        return $budget + [
            'sessionMs' => $sessionMs,
            'httpTimeout' => (int) ceil($sessionMs / 1000) + 5,
        ];
    }

    /**
     * @param  array<string, string>  $source
     * @param  list<array{width: int, height: int, label: string, dpr: int|null, mobile: bool, device?: string}>  $viewports
     * @param  array<string, mixed>  $baseMeta
     * @param  array{width: int, height: int}|null  $measured  the page's CSS size from a load before the shots
     * @return list<array{binary: string, meta: array<string, mixed>}>
     */
    protected function captureViaScreenshot(array $source, array $viewports, array $baseMeta, bool $fullPage, bool $sweep, bool $hideConsent, ?array $measured = null): array
    {
        $endpoint = $this->authenticatedUrl((string) config('revisemy.capture.endpoint'));
        // Browserless runs waitForTimeout before waitForFunction, so the
        // settle (and any scroll sweep) lives in waitForFunction.
        $budgetMs = CaptureSettleScript::budgetMs($sweep);
        $httpTimeout = $this->requestTimeout($budgetMs);
        $isUrl = isset($source['url']);
        $requests = [];

        foreach ($viewports as $viewport) {
            // A full-page URL shot here can't be scaled to fit, so a wide
            // viewport only gets its own DPR when the measured page is short
            // enough (see CaptureDevice::measuredDpr).
            $dpr = $isUrl
                ? CaptureDevice::measuredDpr($viewport, $measured)
                : ($viewport['dpr'] ?? max(1, (int) config('revisemy.capture.device_scale_factor', 2)));
            $settings = ['full_page' => $fullPage] + ($viewport['settings'] ?? CaptureProfile::settings());
            $userAgent = $isUrl ? $viewport['user_agent'] : CaptureDevice::userAgent($viewport);

            $payload = $source + [
                'viewport' => [
                    'width' => $viewport['width'],
                    'height' => $viewport['height'],
                    'deviceScaleFactor' => $dpr,
                ] + ($viewport['mobile'] ? ['isMobile' => true, 'hasTouch' => true] : []),
                'options' => ['type' => 'png', 'fullPage' => $fullPage],
                'gotoOptions' => $this->gotoOptions(),
                'waitForTimeout' => $this->waitMs(),
                'waitForFunction' => [
                    // Chat launchers only float over pages, never over email.
                    'fn' => CaptureSettleScript::functionBody(sweep: $sweep, hideConsent: $hideConsent, hideChat: $isUrl && $settings['hide_chat'], settings: $settings),
                    'timeout' => $budgetMs + CaptureSettleScript::OUTER_HEADROOM_MS,
                ],
            ];

            // Browserless types userAgent from Puppeteer's setUserAgent: an
            // object ({userAgent: …}) on current versions, a string on older
            // ones. The string started coming back as a 400 ("userAgent" must
            // be object), which failed every mobile shot and so the whole
            // capture. Send the object; a server that wants the string gets
            // asked once more with it.
            if ($userAgent !== null) {
                $payload['userAgent'] = ['userAgent' => $userAgent];
            }

            $requests[$viewport['label']] = ['endpoint' => $endpoint, 'payload' => $payload, 'timeout' => $httpTimeout, 'dpr' => $dpr, 'userAgent' => $userAgent];
        }

        ToolProgress::report('Capturing '.ToolProgress::viewports(array_keys($requests)), 'shoot');
        $replies = $this->sendAll($requests);
        $shots = [];

        foreach ($viewports as $viewport) {
            $label = $viewport['label'];
            $request = $requests[$label];
            $response = $replies[$label]['response'];
            $captureMs = $replies[$label]['ms'];
            unset($replies[$label]);

            if ($request['userAgent'] !== null && $response?->status() === 400 && str_contains($response->body(), 'userAgent')) {
                $request['payload']['userAgent'] = $request['userAgent'];
                $started = microtime(true);
                $response = $this->send($endpoint, $request['payload'], $httpTimeout, $label);
                $captureMs += (int) round((microtime(true) - $started) * 1000);
            }

            if (! $response?->successful() || ! @getimagesizefromstring($response->body())) {
                $reason = $response ? $this->failureMessage($label, $response) : $this->unreachableMessage($label);
                $shots[] = CaptureQuality::failedShot($baseMeta + CaptureProfile::meta($viewport, 'screenshot'), $reason);

                continue;
            }

            $shots[] = [
                'binary' => $response->body(),
                'meta' => $baseMeta + ($isUrl ? CaptureProfile::meta($viewport, 'screenshot', $request['dpr']) : [
                    'viewport' => $label,
                    'css_width' => $viewport['width'],
                    'dpr' => $request['dpr'],
                    'mobile' => $viewport['mobile'],
                ]) + ['capture_ms' => $captureMs],
            ];
        }

        return CaptureQuality::requireSuccessfulShot($shots);
    }

    /**
     * Every viewport's request at once, as many side by side as the plan's
     * browsers allow (revisemy.capture.concurrency), so a capture takes as
     * long as its slowest viewport rather than all of them added up. Each
     * viewport is reported as it lands. One the host turned away for being
     * over its concurrent-browser limit (429) is asked again on its own.
     *
     * @param  array<string, array{endpoint: string, payload: array<string, mixed>, timeout: int}>  $requests  keyed by viewport label
     * @return array<string, array{response: Response|null, ms: int}>
     */
    protected function sendAll(array $requests): array
    {
        $started = microtime(true);
        $finished = [];
        $landed = function (string $label) use (&$finished, $started): void {
            $finished[$label] = (int) round((microtime(true) - $started) * 1000);
        };

        $results = Http::batch(function (Batch $batch) use ($requests): void {
            foreach ($requests as $label => $request) {
                $batch->as($label)->timeout($request['timeout'])->withOptions($this->keepAlive())->post($request['endpoint'], $request['payload']);
            }
        })
            ->concurrency(max(1, (int) config('revisemy.capture.concurrency', 3)))
            ->progress(function (Batch $batch, string $label, mixed $response = null) use ($landed): void {
                $landed($label);

                // A reply that isn't a picture (cut off, turned away) is
                // tried again, so it isn't captured yet.
                if (! $response instanceof Response || $response->successful()) {
                    ToolProgress::report('Captured '.ToolProgress::viewport($label), 'shot:'.$label);
                }
            })
            ->catch(fn (Batch $batch, string $label) => $landed($label))
            ->send();

        $replies = [];

        foreach ($requests as $label => $request) {
            $response = $results[$label] ?? null;

            if (! $response instanceof Response) {
                Log::warning('Hosted capture request failed', [
                    'label' => $label,
                    'error' => $response instanceof \Throwable ? $response->getMessage() : 'no reply',
                ]);

                $response = null;
            }

            if ($response?->status() === 429) {
                $again = microtime(true);
                $response = $this->send($request['endpoint'], $request['payload'], $request['timeout'], $label);
                $finished[$label] = (int) round((microtime(true) - $again) * 1000);

                if ($response?->successful()) {
                    ToolProgress::report('Captured '.ToolProgress::viewport($label), 'shot:'.$label);
                }
            }

            $replies[$label] = ['response' => $response, 'ms' => $finished[$label] ?? (int) round((microtime(true) - $started) * 1000)];
        }

        return $replies;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function send(string $endpoint, array $payload, int $timeout, string $label): ?Response
    {
        try {
            return Http::timeout($timeout)->withOptions($this->keepAlive())->post($endpoint, $payload);
        } catch (\Throwable $e) {
            Log::warning('Hosted capture request failed', [
                'label' => $label,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * A shot's request can sit for two minutes with nothing to report. curl
     * calls this about once a second while it waits, which lets a listener
     * (the form's progress stream) send a heartbeat so nothing in between
     * closes the quiet connection.
     *
     * @return array{progress: callable}
     */
    protected function keepAlive(): array
    {
        return ['progress' => static fn () => ToolProgress::heartbeat()];
    }

    protected function unreachableMessage(string $label): string
    {
        return "[capture_provider_failed] Capture timed out or could not reach the screenshot provider at {$label}. Raise REVISEMY_CAPTURE_TIMEOUT, check the Browserless endpoint/key, or fall back to create_review with images as data URLs.";
    }

    protected function failureMessage(string $label, Response $response): string
    {
        $snippet = $this->providerSnippet($response);
        $detail = $snippet !== '' ? " Provider said: {$snippet}." : '';

        return "[capture_provider_failed] Could not capture at {$label} (HTTP {$response->status()}).{$detail} Check Browserless token/quota/endpoint, or fall back to create_review with images as data URLs.";
    }

    protected function providerSnippet(Response $response): string
    {
        $body = trim(preg_replace('/\s+/', ' ', $response->body()) ?? '');

        return $body === '' ? '' : mb_substr($body, 0, 180);
    }

    /**
     * The /function endpoint: configured explicitly, or the screenshot
     * endpoint with /screenshot swapped for /function. Null when neither.
     */
    protected function functionEndpoint(): ?string
    {
        $configured = (string) config('revisemy.capture.function_endpoint');

        if ($configured !== '') {
            return $this->authenticatedUrl($configured);
        }

        $endpoint = (string) config('revisemy.capture.endpoint');
        $swapped = preg_replace('#/screenshot(?=$|\?)#', '/function', $endpoint, 1, $count);

        return $count === 1 ? $this->authenticatedUrl((string) $swapped) : null;
    }

    /**
     * Outer HTTP budget: navigation + settle delay + the page function's own
     * deadline, with headroom so the function always resolves first.
     */
    protected function requestTimeout(int $budgetMs): int
    {
        $timeout = (int) config('revisemy.capture.timeout', 30);

        return $timeout
            + (int) ceil($this->waitMs() / 1000)
            + (int) ceil(($budgetMs + CaptureSettleScript::OUTER_HEADROOM_MS) / 1000)
            + 5;
    }

    /**
     * @return array{waitUntil: string, timeout: int}
     */
    protected function gotoOptions(): array
    {
        return [
            'waitUntil' => (string) config('revisemy.capture.wait_until', 'networkidle2'),
            'timeout' => (int) config('revisemy.capture.timeout', 30) * 1000,
        ];
    }

    protected function waitMs(): int
    {
        return (int) config('revisemy.capture.wait_ms', 1000);
    }

    protected function urlDeviceScaleFactor(): int
    {
        return max(1, (int) config('revisemy.capture.url_device_scale_factor', 1));
    }

    /**
     * @return array{width: int, height: int}
     */
    protected function primaryViewport(): array
    {
        $first = array_values((array) config('revisemy.capture.viewports', []))[0] ?? [1280, 800];

        return [
            'width' => (int) ($first[0] ?? $first['width'] ?? 1280),
            'height' => (int) ($first[1] ?? $first['height'] ?? 800),
            'mobile' => (bool) ($first['mobile'] ?? false),
            'device' => $first['device'] ?? null,
        ];
    }

    /**
     * Browserless (and compatible hosts) expect ?token=…, not a Bearer header.
     */
    protected function authenticatedUrl(string $endpoint): string
    {
        $key = config('revisemy.capture.api_key');

        if (! is_string($key) || $key === '') {
            return $endpoint;
        }

        if (str_contains($endpoint, 'token=')) {
            return $endpoint;
        }

        return $endpoint.(str_contains($endpoint, '?') ? '&' : '?').'token='.urlencode($key);
    }
}
