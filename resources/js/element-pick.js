/**
 * Finding the element under the cursor on a screenshot, from the shot's
 * element list (App\Support\ElementMap::pickList). The web review and the
 * inline review both use it, so a click picks the same element in either.
 *
 * Plain script, no imports or exports: app.js imports it for the web, and
 * App\Mcp\Resources\ReviewApp inlines it as it is, because the sandboxed
 * inline review can't load a shared chunk.
 *
 * A list is {w, h, vw, vh, kinds, e}: w and h are the page's CSS size the
 * image shows, and each row of e is [kind, x, y, w, h, parent, text, flags]
 * in CSS px. Positions in and out are shares of the image (0–1).
 */

(() => {
    // Words inside these belong to them: a click on a button's label picks the button.
    const HOLDS_TEXT = new Set(['Heading', 'Paragraph', 'Link', 'Button', 'List item', 'Label', 'Quote', 'Tab', 'Field']);

    const HOLDS_GRAPHIC = new Set(['Link', 'Button', 'Tab']);

    const NOT_PICKABLE = 1;

    const loaded = new Map();

    function kindOf(list, index) {
        return list.kinds[list.e[index][0]] ?? 'Element';
    }

    /**
     * Fetch a shot's element list once per URL. Resolves to null when the shot
     * has none or it can't be read.
     */
    function load(url) {
        if (! url) {
            return Promise.resolve(null);
        }
        if (! loaded.has(url)) {
            loaded.set(url, fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((response) => (response.ok ? response.json() : null))
                .then((list) => (list && Array.isArray(list.e) ? list : null))
                .catch(() => null));
        }
        return loaded.get(url);
    }

    /**
     * The element at (nx, ny): the smallest one under it no bigger than a
     * screen, so a click on empty space in a long section picks nothing.
     */
    function at(list, nx, ny, skip = () => false) {
        if (! list || ! list.e.length) {
            return null;
        }
        const x = nx * list.w;
        const y = ny * list.h;
        const screen = Math.max(1, list.vw * list.vh);
        let best = null;
        let bestArea = Infinity;
        for (let i = 0; i < list.e.length; i++) {
            const [, ex, ey, ew, eh, , , flags] = list.e[i];
            const area = ew * eh;
            // Equal boxes go to the later one: map order is document order, so
            // that's the innermost (a list, its item, the link: the link).
            if (flags & NOT_PICKABLE || area > screen || area > bestArea || skip(i)) {
                continue;
            }
            if (x >= ex && x <= ex + ew && y >= ey && y <= ey + eh) {
                best = i;
                bestArea = area;
            }
        }
        // Loose words go to the element they're part of, and so does a graphic
        // inside a link or button: often it is the label, drawn (Apple's nav).
        if (best !== null && ['Text', 'Graphic'].includes(kindOf(list, best))) {
            const parent = list.e[best][5];
            const holders = kindOf(list, best) === 'Text' ? HOLDS_TEXT : HOLDS_GRAPHIC;
            if (parent !== null && list.e[parent] && holders.has(kindOf(list, parent))) {
                best = parent;
            }
        }
        return best;
    }

    /** The element's box as shares of the image. */
    function box(list, index) {
        const [, x, y, w, h] = list.e[index];
        return { x: x / list.w, y: y / list.h, w: w / list.w, h: h / list.h };
    }

    /** Whether row i is the one at `ancestor`, or sits inside it. */
    function within(list, i, ancestor) {
        for (let up = i, seen = 0; up !== null && up !== undefined && list.e[up] && seen < 64; up = list.e[up][5], seen++) {
            if (up === ancestor) {
                return true;
            }
        }
        return false;
    }

    /** Whether the element sits in a row with a sibling, so beside it means left or right. */
    function inRow(list, index) {
        const [, x, y, w, h, parent] = list.e[index];
        return parent !== null && list.e.some(([, sx, sy, sw, sh, sibling, , flags], i) => i !== index
            && sibling === parent && ! (flags & NOT_PICKABLE)
            && (sx >= x + w - 1 || sx + sw <= x + 1)
            && Math.min(y + h, sy + sh) - Math.max(y, sy) > Math.min(h, sh) / 2);
    }

    /**
     * Where a part being moved would land with the pointer at (nx, ny): which
     * element it goes next to, and on which side. Never next to itself.
     */
    function drop(list, nx, ny, moving = null) {
        const index = at(list, nx, ny, (i) => moving !== null && within(list, i, moving));
        if (index === null) {
            return null;
        }
        const b = box(list, index);
        const place = inRow(list, index)
            ? (nx < b.x + b.w / 2 ? 'left' : 'right')
            : (ny < b.y + b.h / 2 ? 'above' : 'below');
        return {
            index,
            place,
            line: {
                x: place === 'right' ? b.x + b.w : b.x,
                y: place === 'below' ? b.y + b.h : b.y,
                w: ['left', 'right'].includes(place) ? 0 : b.w,
                h: ['left', 'right'].includes(place) ? b.h : 0,
            },
        };
    }

    /**
     * The arrow from a marked part to the line it moves to, as an SVG path in
     * a box as wide and tall as the picture (width and height in any unit).
     * Empty when the two are too close for one to help.
     */
    function arrow(from, line, width, height) {
        const start = { x: from.x + (from.w || 0) / 2, y: from.y + (from.h || 0) / 2 };
        const end = { x: line.x + line.w / 2, y: line.y + line.h / 2 };
        // Leave from the edge that faces the line.
        if (line.h) {
            start.x = end.x > start.x ? from.x + (from.w || 0) : from.x;
        } else {
            start.y = end.y > start.y ? from.y + (from.h || 0) : from.y;
        }
        const [sx, sy, ex, ey] = [start.x * width, start.y * height, end.x * width, end.y * height];
        const reach = Math.hypot(ex - sx, ey - sy);
        if (reach < width * 0.03) {
            return '';
        }
        const cx = (sx + ex) / 2 + (ey - sy) * 0.18;
        const cy = (sy + ey) / 2 - (ex - sx) * 0.18;
        const angle = Math.atan2(ey - cy, ex - cx);
        const size = Math.min(reach / 3, width * 0.014);
        const tip = (turn) => `${(ex - Math.cos(angle + turn) * size).toFixed(1)} ${(ey - Math.sin(angle + turn) * size).toFixed(1)}`;
        return `M${sx.toFixed(1)} ${sy.toFixed(1)}Q${cx.toFixed(1)} ${cy.toFixed(1)} ${ex.toFixed(1)} ${ey.toFixed(1)}`
            + `M${tip(0.5)}L${ex.toFixed(1)} ${ey.toFixed(1)}L${tip(-0.5)}`;
    }

    /** Button “Get started” */
    function name(list, index) {
        const words = list.e[index][6];
        return kindOf(list, index) + (words ? ` “${words.length > 40 ? words.slice(0, 39) + '…' : words}”` : '');
    }

    /** Button · Get started · 151 × 52 */
    function label(list, index) {
        const row = list.e[index];
        return [kindOf(list, index), row[6], `${Math.round(row[3])} × ${Math.round(row[4])}`].filter(Boolean).join(' · ');
    }

    /** Styles for a 4px line on the picture, lying down or standing up. */
    window.rmLineStyle = (line) => `left:calc(${line.x * 100}% - ${line.h ? 2 : 0}px);top:calc(${line.y * 100}% - ${line.h ? 0 : 2}px);`
        + (line.h ? `width:4px;height:${line.h * 100}%` : `height:4px;width:${line.w * 100}%`);

    window.rmPick = { load, at, box, drop, arrow, name, label, kind: kindOf };
})();
