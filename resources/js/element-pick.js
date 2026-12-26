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

    /** What another part can be put inside. */
    const HOLDS_PARTS = new Set(['Box', 'Section', 'Header', 'Footer', 'Main', 'Article', 'Aside', 'Navigation', 'List', 'List item', 'Form', 'Figure', 'Dialog']);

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

    /**
     * The word nearest (nx, ny), as [line, word], or null when none is close.
     * `owner` keeps to one element's words, however far off the pointer is
     * inside its box.
     */
    function wordAt(list, nx, ny, owner = null) {
        const [x, y] = [nx * list.w, ny * list.h];
        let best = null;
        let bestGap = owner === null ? 3 : 28;
        (list.l || []).forEach(([element, top, height, spans], line) => {
            if (owner !== null && element !== owner) {
                return;
            }
            const up = Math.max(top - y, y - top - height, 0);
            for (let i = 0; i < spans.length; i += 2) {
                const gap = up * 4 + Math.max(spans[i] - x, x - spans[i] - spans[i + 1], 0) * (owner === null ? 1 : 0.1);
                if (up <= bestGap && gap <= bestGap * (owner === null ? 1 : 8) && (best === null || gap < best.gap)) {
                    best = { at: [line, i / 2], gap };
                }
            }
        });
        return best && best.at;
    }

    /**
     * The words from the one at (ax, ay) to the one at (bx, by), when both are
     * in the same text: what they say, and a box for each line. Null means the
     * drag is a box, not a run of words.
     */
    function words(list, ax, ay, bx, by) {
        const from = list && list.l ? wordAt(list, ax, ay) : null;
        const owner = from && list.l[from[0]][0];
        const to = from && wordAt(list, bx, by, owner);
        if (! to) {
            return null;
        }
        const [first, last] = from[0] < to[0] || (from[0] === to[0] && from[1] <= to[1]) ? [from, to] : [to, from];
        const quote = [];
        const rects = [];
        for (let line = first[0]; line <= last[0]; line++) {
            const [element, y, h, spans, text] = list.l[line];
            if (element !== owner) {
                continue;
            }
            const start = line === first[0] ? first[1] : 0;
            const end = line === last[0] ? last[1] : spans.length / 2 - 1;
            const x = spans[start * 2];
            quote.push(...text.split(' ').slice(start, end + 1));
            rects.push({ x: x / list.w, y: y / list.h, w: (spans[end * 2] + spans[end * 2 + 1] - x) / list.w, h: h / list.h });
        }
        return { at: [...first, ...last], element: owner, quote: quote.join(' '), rects };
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
     * The other part, while someone points at where theirs goes: 'move' puts it
     * beside one, 'inside' puts it in one, 'match' makes it look like one.
     * Never the part itself, or one inside it.
     */
    function drop(list, nx, ny, moving = null, mode = 'move') {
        const own = (i) => moving !== null && within(list, i, moving);
        const index = mode === 'inside' ? holder(list, nx, ny, moving, own) : at(list, nx, ny, own);
        if (index === null) {
            return null;
        }
        const b = box(list, index);
        if (mode !== 'move') {
            return { index, mode, place: mode === 'inside' ? 'inside' : null, landing: b };
        }
        const place = inRow(list, index)
            ? (nx < b.x + b.w / 2 ? 'left' : 'right')
            : (ny < b.y + b.h / 2 ? 'above' : 'below');
        return {
            index,
            mode,
            place,
            line: {
                x: place === 'right' ? b.x + b.w : b.x,
                y: place === 'below' ? b.y + b.h : b.y,
                w: ['left', 'right'].includes(place) ? 0 : b.w,
                h: ['left', 'right'].includes(place) ? b.h : 0,
            },
        };
    }

    /** The smallest part at (nx, ny) that holds others, and doesn't hold this one already. */
    function holder(list, nx, ny, moving, own) {
        const x = nx * list.w;
        const y = ny * list.h;
        let best = null;
        let bestArea = list.w * list.h * 0.95;
        list.e.forEach(([, ex, ey, ew, eh, , , flags], i) => {
            if (ew * eh <= bestArea && ! (flags & NOT_PICKABLE) && HOLDS_PARTS.has(kindOf(list, i))
                && x >= ex && x <= ex + ew && y >= ey && y <= ey + eh
                && ! own(i) && ! (moving !== null && within(list, moving, i))) {
                best = i;
                bestArea = ew * eh;
            }
        });
        return best;
    }

    /** Where the line from a box's middle to (x, y) leaves the box. */
    function edge(b, x, y) {
        const cx = b.x + b.w / 2;
        const cy = b.y + b.h / 2;
        const reach = Math.max(Math.abs(x - cx) / (b.w / 2 || 1), Math.abs(y - cy) / (b.h / 2 || 1), 1);
        return { x: cx + (x - cx) / reach, y: cy + (y - cy) / reach };
    }

    /**
     * The arrow from a marked part to the line or part it goes to, as an SVG
     * path in a box as wide and tall as the picture (width and height in any
     * unit). Empty when the two are too close for one to help.
     */
    function arrow(from, to, width, height) {
        const px = (b) => ({ x: b.x * width, y: b.y * height, w: (b.w || 0) * width, h: (b.h || 0) * height });
        const [a, b] = [px(from), px(to)];
        const start = { x: a.x + a.w / 2, y: a.y + a.h / 2 };
        let end = { x: b.x + b.w / 2, y: b.y + b.h / 2 };
        if (b.w && b.h) {
            Object.assign(start, edge(a, end.x, end.y));
            end = edge(b, start.x, start.y);
        } else if (b.h) {
            // Leave from the edge that faces the line.
            start.x = end.x > start.x ? a.x + a.w : a.x;
        } else {
            start.y = end.y > start.y ? a.y + a.h : a.y;
        }
        const [sx, sy, ex, ey] = [start.x, start.y, end.x, end.y];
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

    /** Hand-drawn lines ([x, y] shares of the picture) as one smooth SVG path. */
    function ink(strokes, width, height) {
        const at2 = ([x, y]) => `${(x * width).toFixed(1)} ${(y * height).toFixed(1)}`;
        return (strokes || []).map((points) => 'M' + at2(points[0]) + points.slice(1, -1).map((point, i) => {
            const next = points[i + 2];
            return 'Q' + at2(point) + ' ' + at2([(point[0] + next[0]) / 2, (point[1] + next[1]) / 2]);
        }).join('') + 'L' + at2(points[points.length - 1])).join('');
    }

    /**
     * A drawn line with the points that don't change its shape left out.
     * `slack` is how far off a point may be, as a share of the picture's width.
     */
    function trim(points, slack = 0.002, aspect = 1) {
        if (points.length < 3) {
            return points;
        }
        const [[ax, ay], [bx, by]] = [points[0], points[points.length - 1]];
        const [dx, dy] = [bx - ax, (by - ay) * aspect];
        const length = Math.hypot(dx, dy);
        let far = 0;
        let farAt = 0;
        for (let i = 1; i < points.length - 1; i++) {
            const [ex, ey] = [points[i][0] - ax, (points[i][1] - ay) * aspect];
            const off = length ? Math.abs(ex * dy - ey * dx) / length : Math.hypot(ex, ey);
            if (off > far) {
                [far, farAt] = [off, i];
            }
        }
        return far <= slack
            ? [points[0], points[points.length - 1]]
            : [...trim(points.slice(0, farAt + 1), slack, aspect).slice(0, -1), ...trim(points.slice(farAt), slack, aspect)];
    }

    /** Bigger or smaller: the size it's pulled to, from the corner that stays. */
    function scaled(from, scale) {
        return { x: from.x, y: from.y, w: from.w * scale / 100, h: from.h * scale / 100 };
    }

    /** The scale (in percent) that puts a part's far corner at the pointer, in the part's own box. */
    function scaleTo(rect, clientX, clientY) {
        const [w, h] = [rect.width || 1, rect.height || 1];
        // Along the diagonal, so either direction pulls it.
        const along = ((clientX - rect.left) * w + (clientY - rect.top) * h) / (w * w + h * h);
        return Math.min(400, Math.max(10, Math.round(along * 100)));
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

    window.rmBoxStyle = (b) => `left:${b.x * 100}%;top:${b.y * 100}%;width:${b.w * 100}%;height:${b.h * 100}%`;

    window.rmPick = { load, at, box, words, drop, arrow, ink, trim, scaled, scaleTo, name, label, kind: kindOf };
})();
