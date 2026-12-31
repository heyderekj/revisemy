import { createContext, domToCanvas } from 'modern-screenshot';

/*
 * The widget's camera, loaded when someone opens it: a picture of what's on
 * the screen, drawn by the browser from the page's own elements, and what
 * those elements are. WidgetController::picture() adds elements(), the same
 * collector a capture runs.
 */
const MARK = 'data-revisemy-at';
const MAX_WIDTH = 2400;
const TIMEOUT = 15000;

/*
 * The copy that gets drawn has no scroll of its own: the whole page is
 * shifted instead. Whatever is fixed or stuck to the window would then land
 * where it sits at the top of the page, so each is put back where it was.
 */
function holdInPlace(scrollX, scrollY, skip) {
    const places = [];

    for (const el of document.body.querySelectorAll('*')) {
        const { position, display } = skip(el) ? {} : getComputedStyle(el);
        if ((position !== 'fixed' && position !== 'sticky') || display === 'none') {
            continue;
        }

        const now = el.getBoundingClientRect();
        let place;
        if (position === 'fixed') {
            place = {
                position, top: `${now.top + scrollY}px`, left: `${now.left + scrollX}px`, right: 'auto', bottom: 'auto',
                width: `${now.width}px`, height: `${now.height}px`, margin: '0', transform: 'none', translate: 'none',
            };
        } else {
            const [was, priority] = [el.style.getPropertyValue('position'), el.style.getPropertyPriority('position')];
            el.style.setProperty('position', 'relative', 'important');
            const loose = el.getBoundingClientRect();
            was ? el.style.setProperty('position', was, priority) : el.style.removeProperty('position');
            place = {
                position: 'relative', top: `${now.top - loose.top}px`, left: `${now.left - loose.left}px`, right: 'auto', bottom: 'auto',
            };
        }

        pin(places, el, place);
    }

    return places;
}

/* What an element's copy is drawn with, over its own styles. */
function pin(places, el, place) {
    el.setAttribute(MARK, places.length);
    places.push([el, place]);
}

/*
 * How far a centred block sits from its parent's edge, when the browser won't
 * say: Chrome gives `margin: 0 auto` as 0 inside a parent that clips.
 */
function hiddenMargin(el, style, box) {
    const parent = el.parentElement;
    const around = getComputedStyle(parent);
    if (style.position !== 'static' || style.float !== 'none' || style.direction !== 'ltr' || !/^(block|flex|grid|flow-root)$/.test(style.display)
        || parseFloat(style.marginLeft) !== 0 || !/^(block|flow-root|list-item)$/.test(around.display) || Math.abs(box.width - el.offsetWidth) > 1) {
        return 0;
    }
    const gap = box.left - parent.getBoundingClientRect().left - parent.clientLeft - parseFloat(around.paddingLeft) + parent.scrollLeft;

    return gap > 1 ? gap : 0;
}

/*
 * What's off the screen keeps its size and loses its insides, so a long page
 * doesn't fetch and draw every picture on it. Only blocks, which keep their
 * height without them, and above the screen only those whose children's
 * margins can't reach outside. Nothing held in place goes with them.
 */
function emptied({ width, height }, skip, places) {
    const out = new Set();
    const visit = (el) => {
        if (skip(el) || el instanceof SVGElement) {
            return;
        }
        const box = el.getBoundingClientRect();
        const style = getComputedStyle(el);
        const { display, overflowX, overflowY } = style;
        const margin = el === document.body ? 0 : hiddenMargin(el, style, box);
        if (margin) {
            pin(places, el, { 'margin-left': `${margin}px`, 'margin-right': '0px' });
        }
        const clips = overflowX !== 'visible' && overflowY !== 'visible';
        const spills = !clips && (el.scrollWidth > el.clientWidth + 1 || el.scrollHeight > el.clientHeight + 1);
        const above = box.bottom < 0 && (clips || /^(flex|grid|flow-root)$/.test(display));
        const off = above || (box.top > height && display !== 'inline') || box.left > width;
        if (off && box.width && box.height && !spills && /^(block|flex|grid|flow-root)$/.test(display) && !el.querySelector(`[${MARK}]`)) {
            out.add(el);

            return;
        }
        for (const child of el.children) {
            visit(child);
        }
    };
    visit(document.body);

    return out;
}

/*
 * The copy is drawn as XML, where one attribute like wire:key or @click
 * leaves the whole picture blank. Only what changes how a thing looks stays.
 */
function tidy(copy) {
    for (const { name } of [...copy.attributes]) {
        if (!/^[a-z][\w-]*$/i.test(name) && !/^(xlink|xml|xmlns):/.test(name) || /^(on|x-|data-)/.test(name)) {
            copy.removeAttribute(name);
        }
    }
}

/*
 * Fonts from another address, as Google's and most icon sets are: a page
 * can't read such a stylesheet, but it can usually fetch it. The faces in use
 * go in a sheet that applies to nothing, where the drawing finds them.
 */
const sheets = new Map();

async function borrowFonts() {
    const texts = await Promise.all([...document.styleSheets].map((sheet) => {
        try {
            return sheet.cssRules && null;
        } catch {
            if (!sheets.has(sheet.href)) {
                sheets.set(sheet.href, fetch(sheet.href, { credentials: 'omit', signal: AbortSignal.timeout?.(3000) })
                    .then((response) => (response.ok ? response.text() : ''))
                    .then((text) => [sheet.href, text])
                    .catch(() => null));
            }

            return sheets.get(sheet.href);
        }
    }));

    const style = document.createElement('style');
    style.media = 'not all';
    document.head.append(style);

    const plain = (value) => (value || '').replace(/["'\s]/g, '').toLowerCase();
    const same = (value, other) => plain(value) === plain(other);
    const loaded = [...document.fonts].filter((face) => face.status === 'loaded');

    for (const [href, text] of texts.filter(Boolean)) {
        for (const [block] of text.matchAll(/@font-face\s*\{[^}]*\}/gi)) {
            const rule = block.replace(/url\(\s*(["']?)(.*?)\1\s*\)/g, (all, _, url) => {
                try { return `url("${new URL(url, href).href}")`; } catch { return all; }
            });
            try {
                const at = style.sheet.insertRule(rule, style.sheet.cssRules.length);
                const face = style.sheet.cssRules[at].style;
                const range = face.getPropertyValue('unicode-range');
                // A family can come in dozens of alphabets. Only what's been drawn with.
                if (!loaded.some((font) => same(font.family, face.getPropertyValue('font-family'))
                    && (!range || same(font.unicodeRange, range))
                    && same(font.style, face.getPropertyValue('font-style') || 'normal'))) {
                    style.sheet.deleteRule(at);
                }
            } catch { /* not a rule this browser knows */ }
        }
    }

    return style;
}

/* A page the browser couldn't draw comes back as one flat colour. */
function blank(canvas) {
    const small = Object.assign(document.createElement('canvas'), { width: 64, height: 64 });
    const context = small.getContext('2d');
    context.drawImage(canvas, 0, 0, 64, 64);
    const pixels = new Uint32Array(context.getImageData(0, 0, 64, 64).data.buffer);

    return pixels.every((pixel) => pixel === pixels[0]);
}

/* The page's element map, cut down to what the picture shows. */
function inView(map, { width, height, scrollX, scrollY }) {
    const moved = new Map();
    const elements = [];

    map.elements.forEach((element, at) => {
        const box = { ...element.box, x: element.box.x - scrollX, y: element.box.y - scrollY };
        if (box.x >= width || box.y >= height || box.x + box.w <= 0 || box.y + box.h <= 0) {
            return;
        }
        // The nearest one around it that's still here.
        let parent = element.parent;
        while (parent !== null && !moved.has(parent)) {
            parent = map.elements[parent].parent;
        }
        moved.set(at, elements.length);
        const { fixed, ...rest } = element;
        elements.push({ ...rest, box, parent: parent === null ? null : moved.get(parent) });
    });

    return {
        version: map.version,
        docWidth: width,
        docHeight: height,
        viewport: { width, height },
        elements,
        lines: map.lines
            .filter(([owner, y, h]) => moved.has(owner) && y - scrollY >= 0 && y + h - scrollY <= height)
            .map(([owner, y, h, spans, words]) => [moved.get(owner), y - scrollY, h, spans.map((n, at) => (at % 2 ? n : n - scrollX)), words]),
    };
}

async function take({ width, height, scrollX, scrollY, skip }) {
    const scale = Math.min(window.devicePixelRatio || 1, 2, MAX_WIDTH / width);
    const page = getComputedStyle(document.documentElement).backgroundColor;
    let elements = null;
    try {
        elements = inView(window.__reviseMyWidget.elements(), { width, height, scrollX, scrollY });
    } catch { /* the picture is enough */ }

    const places = holdInPlace(scrollX, scrollY, skip);
    let late;
    let fonts = null;
    try {
        const empty = emptied({ width, height }, skip, places);
        fonts = await borrowFonts().catch(() => null);
        const context = await createContext(document.documentElement, {
            width,
            height,
            scale,
            // It waits this long for pictures still to come, and a lazy one
            // further down never does. What it fetches after gets longer.
            timeout: 300,
            autoDestruct: true,
            backgroundColor: /^(transparent|rgba\(.*, 0\))$/.test(page) ? '#fff' : page,
            style: { transform: `translate(${-scrollX}px, ${-scrollY}px)`, transformOrigin: '0 0' },
            filter: (node) => !skip(node) && !/^(script|noscript|template)$/i.test(node.nodeName) && !empty.has(node.parentNode),
            onCloneEachNode: (copy) => {
                if (!copy.attributes) {
                    return;
                }
                const at = copy.getAttribute(MARK);
                tidy(copy);
                for (const [name, value] of Object.entries(places[at]?.[1] ?? {})) {
                    copy.style.setProperty(name, value, 'important');
                }
            },
        });
        context.timeout = 5000;
        const canvas = await Promise.race([
            domToCanvas(context),
            new Promise((_, reject) => { late = setTimeout(() => reject(new Error('slow')), TIMEOUT); }),
        ]);
        if (elements?.elements.length && blank(canvas)) {
            throw new Error('blank');
        }
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.88));
        if (!blob) {
            throw new Error('empty');
        }

        return { blob, dpr: canvas.width / width, elements };
    } finally {
        clearTimeout(late);
        fonts?.remove();
        places.forEach(([el]) => el.removeAttribute(MARK));
    }
}

window.__reviseMyWidget = { take };
