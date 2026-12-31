import css from '../css/widget.css?inline';

/*
 * The feedback widget a site loads with one script tag:
 *
 *   <script src="https://revisemy.com/widget.js" data-key="w_…" async></script>
 *
 * Like is a green pen and Don't like a red one. Pick either or both, draw on
 * the page, send. It goes to the owner's reviews with a picture of what was
 * on the screen (App\Services\WidgetInbox).
 *
 * data-show="link" keeps it hidden until the address ends in ?feedback, then
 * shows it for the rest of that visit. data-side="left" moves it over.
 *
 * It runs in other people's pages, so it stays in one element with a shadow
 * root and loads nothing more until it's opened.
 */
const script = document.currentScript ?? document.querySelector('script[data-key][src*="/widget.js"]');
const key = script?.dataset.key;
const DEMO = 'demo';
const SVG = 'http://www.w3.org/2000/svg';

const ICONS = {
    close: '<path d="M6 6l12 12M18 6L6 18"/>',
    undo: '<path d="M9 14L4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3"/>',
};
const icon = (name) => `<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name]}</svg>`;

// ReviseMy's mark, traced from the app icon: a note, and the line it's drawing.
const GLYPH = '<path fill-rule="evenodd" d="M45 88.3 179.2 54.7 205.5 159.7 172 168.3 144 198.8 104.7 185.3 71.3 193.5ZM73.8 105.5 88.7 164.8 106 160.3 137 171.3 159.3 147.2 176.7 142.8 162 83.7Z"/><path class="bar" d="M144 198.8h112v20H144z"/>';
const glyph = '<svg class="glyph" viewBox="43 52 213 169" aria-hidden="true">' + GLYPH + '</svg>';
const tile = '<svg class="tile" viewBox="0 0 256 256" aria-hidden="true">' + GLYPH + '</svg>';

// What each pen draws.
const SQUIGGLE = '<svg class="squiggle" viewBox="0 0 100 28" aria-hidden="true"><path d="M5 20C14 10 23 4 29 6c8 3-4 15 4 17 10 3 19-17 29-15 8 2-2 13 6 15 9 2 18-6 27-12"/></svg>';

const remember = {
    get: (store, name) => { try { return window[store].getItem(name); } catch { return null; } },
    set: (store, name, value) => { try { window[store].setItem(name, value); } catch { /* private window */ } },
};

function wanted() {
    if (script.dataset.show !== 'link') {
        return true;
    }
    if (new URLSearchParams(location.search).has('feedback')) {
        remember.set('sessionStorage', 'revisemy-feedback', '1');
    }

    return remember.get('sessionStorage', 'revisemy-feedback') === '1';
}

function start() {
    const base = new URL(script.src).origin;
    const host = document.createElement('div');
    // The mark an element map skips, so the widget is never part of the page.
    host.setAttribute('data-rm-capture', 'widget');
    host.dataset.side = script.dataset.side === 'left' ? 'left' : 'right';

    const root = host.attachShadow({ mode: 'open' });
    root.innerHTML = `
        <div class="widget">
            <button type="button" class="pill btn-lit" aria-expanded="false">${glyph}Feedback</button>
            <div class="sheet" hidden aria-hidden="true"><svg></svg></div>
            <form class="card" role="dialog" aria-label="Feedback" hidden>
                <div class="head">
                    ${tile}
                    <h2 tabindex="-1" aria-live="polite">Feedback</h2>
                    <button type="button" class="round undo" aria-label="Undo line" title="Undo line" hidden>${icon('undo')}</button>
                    <button type="button" class="round close" aria-label="Close" title="Close">${icon('close')}</button>
                </div>
                <p class="done" hidden></p>
                <div class="ask">
                    <div class="feelings">
                        <button type="button" class="btn-quiet" data-feeling="like" aria-pressed="false">${SQUIGGLE}Like</button>
                        <button type="button" class="btn-quiet" data-feeling="dislike" aria-pressed="false">${SQUIGGLE}Don’t like</button>
                    </div>
                    <textarea rows="3" maxlength="2000" placeholder="What works? What would you change?" aria-label="Your note"></textarea>
                    <input type="text" maxlength="40" autocomplete="name" placeholder="Name (optional)" aria-label="Name (optional)">
                    <p class="kept">ReviseMy sends a picture of what’s on your screen. <a href="${base}/privacy" target="_blank" rel="noopener">Privacy</a></p>
                    <p class="problem" role="alert" hidden></p>
                    <button type="submit" class="send btn-lit">Send</button>
                </div>
            </form>
        </div>`;

    // The tokens are written for a page. Here the page is the shadow host.
    const styles = css.replace(/:root\b/g, ':host').replace(/\.dark(?=[\s{])/g, ':host(.dark)');
    try {
        const sheet = new CSSStyleSheet();
        sheet.replaceSync(styles);
        root.adoptedStyleSheets = [sheet];
    } catch {
        root.prepend(Object.assign(document.createElement('style'), { textContent: styles }));
    }

    // A shadow root can't bring its own font, so the page is lent it under a
    // name no site uses. One that won't allow it gets the system's.
    const lend = (weight) => {
        try {
            const face = new FontFace('ReviseMy Figtree', `url(${base}/widget/figtree-${weight}.woff2)`, { weight: String(weight), display: 'swap' });
            document.fonts.add(face);
            face.load().catch(() => document.fonts.delete(face));
        } catch { /* no FontFace */ }
    };
    lend(600);

    const night = matchMedia('(prefers-color-scheme: dark)');
    const dress = () => host.classList.toggle('dark', night.matches);
    night.addEventListener?.('change', dress);
    dress();

    const $ = (selector) => root.querySelector(selector);
    const [widget, pill, sheet, card, title, done, ask, note, name, problem, undo, send] = [
        '.widget', '.pill', '.sheet', '.card', 'h2', '.done', '.ask', 'textarea', 'input', '.problem', '.undo', '.send',
    ].map($);
    const lines = $('.sheet svg');
    const pens = [...root.querySelectorAll('[data-feeling]')];

    let strokes = [];
    let line = null;
    // The pen in hand: like, dislike or none.
    let pen = null;
    let picture = null;
    let busy = false;
    let size = null;
    let closing = null;

    name.value = remember.get('localStorage', 'revisemy-name') ?? '';

    const say = (words) => {
        problem.textContent = words ?? '';
        problem.hidden = !words;
    };

    const refresh = () => {
        pens.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.feeling === pen)));
        sheet.dataset.pen = pen ?? '';
        undo.hidden = strokes.length === 0 || ask.hidden;
        if (!ask.hidden) {
            title.textContent = pen && !strokes.length ? 'Draw on the page' : 'Feedback';
        }
        send.disabled = busy || (pen === null && !note.value.trim());
        send.textContent = busy ? 'Sending…' : 'Send';
    };

    // Loaded when it's first opened. A page that won't let it load, or one
    // the browser can't draw, is said so when someone sends.
    let tools = null;
    let lent = false;
    const load = () => tools ??= new Promise((resolve, reject) => {
        const tag = document.createElement('script');
        tag.src = `${base}/widget/picture.js`;
        tag.onload = () => (window.__reviseMyWidget ? resolve(window.__reviseMyWidget) : reject(new Error('blocked')));
        tag.onerror = () => { tools = null; reject(new Error('blocked')); };
        document.head.append(tag);
    });

    /*
     * The page scrolls until a pen is picked, so people can get to the part
     * they mean. Then it holds still, and the picture can be taken while they
     * draw and type.
     */
    const hold = () => {
        if (size) {
            return;
        }
        size = {
            width: document.documentElement.clientWidth, height: window.innerHeight,
            scrollX: window.scrollX, scrollY: window.scrollY,
        };
        sheet.hidden = false;
    };
    const release = () => {
        [size, picture] = [null, null];
        sheet.hidden = true;
    };
    const take = () => {
        if (!picture) {
            const mine = load().then((tool) => tool.take({ ...size, skip: (node) => node === host }));
            mine.catch(() => { picture = picture === mine ? null : picture; });
            picture = mine;
        }

        return picture;
    };

    const open = () => {
        clearTimeout(closing);
        lent = lent || lend(400) || true;
        release();
        [strokes, line, pen, busy] = [[], null, null, false];
        lines.replaceChildren();
        note.value = '';
        ask.hidden = false;
        done.hidden = true;
        say();
        refresh();
        card.hidden = false;
        widget.classList.remove('sent');
        widget.classList.add('open');
        pill.setAttribute('aria-expanded', 'true');
        // On a phone this would bring the keyboard up over the page.
        (matchMedia('(hover: hover)').matches ? note : title).focus({ preventScroll: true });
        load().catch(() => {});
    };

    const close = () => {
        clearTimeout(closing);
        release();
        card.hidden = true;
        widget.classList.remove('open', 'drawing');
        pill.setAttribute('aria-expanded', 'false');
        pill.focus({ preventScroll: true });
    };

    const point = (event) => [event.clientX, event.clientY];
    const draw = () => line.shapes.forEach((shape) => shape.setAttribute('points', line.points.map((at) => at.join()).join(' ')));

    sheet.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || !event.isPrimary || busy || pen === null) {
            return;
        }
        event.preventDefault();
        root.activeElement?.blur();
        try { sheet.setPointerCapture(event.pointerId); } catch { /* already up */ }
        const shapes = ['edge', 'ink'].map((kind) => {
            const shape = document.createElementNS(SVG, 'polyline');
            shape.setAttribute('class', `${kind} ${pen}`);
            lines.append(shape);

            return shape;
        });
        line = { points: [point(event)], shapes, pen };
        widget.classList.add('drawing');
    });
    sheet.addEventListener('pointermove', (event) => {
        if (!line || !event.isPrimary) {
            return;
        }
        const [x, y] = point(event);
        const [lastX, lastY] = line.points[line.points.length - 1];
        if (Math.hypot(x - lastX, y - lastY) > 3) {
            line.points.push([x, y]);
            draw();
        }
    });
    const lift = () => {
        if (!line) {
            return;
        }
        // A tap isn't a line. The server keeps 12 lines and 400 points.
        if (line.points.length > 2 && strokes.length < 12) {
            strokes.push(line);
        } else {
            line.shapes.forEach((shape) => shape.remove());
        }
        line = null;
        widget.classList.remove('drawing');
        refresh();
    };
    sheet.addEventListener('pointerup', lift);
    sheet.addEventListener('pointercancel', lift);

    // The drawing is on what's in view, so the page holds still under it.
    const still = (event) => {
        if (size && !event.composedPath().includes(note)) {
            event.preventDefault();
        }
    };
    window.addEventListener('wheel', still, { passive: false });
    window.addEventListener('touchmove', still, { passive: false });
    window.addEventListener('resize', () => {
        // A phone's keyboard changes the height, not the width.
        if (size && !busy && !ask.hidden && document.documentElement.clientWidth !== size.width) {
            close();
        }
    });

    undo.addEventListener('click', () => {
        strokes.pop()?.shapes.forEach((shape) => shape.remove());
        refresh();
        if (undo.hidden) {
            note.focus({ preventScroll: true });
        }
    });

    pens.forEach((button) => button.addEventListener('click', () => {
        if (busy) {
            return;
        }
        // Pressed again before it's drawn anything, the pen goes back.
        pen = pen === button.dataset.feeling && !strokes.length ? null : button.dataset.feeling;
        say();
        if (pen) {
            hold();
            take().catch(() => {});
        } else {
            release();
        }
        refresh();
    }));
    note.addEventListener('input', refresh);

    // Every line keeps its share of the 400 points the server takes.
    const drawn = (by) => strokes.filter((stroke) => stroke.pen === by).map(({ points }) => {
        const step = Math.ceil(points.length / Math.floor(400 / strokes.length - 1));

        return points
            .filter((_, at) => at % step === 0 || at === points.length - 1)
            .map(([x, y]) => [+(x / size.width).toFixed(4), +(y / size.height).toFixed(4)]);
    });

    const post = async () => {
        const { blob, dpr, elements } = await take();
        if (key === DEMO) {
            return;
        }
        const form = new FormData();
        if (pen) {
            form.append('feeling', pen);
        }
        form.append('note', note.value.trim());
        form.append('name', name.value.trim());
        form.append('page', location.origin + location.pathname);
        form.append('picture', blob, 'page.jpg');
        form.append('dpr', String(dpr));
        form.append('strokes', JSON.stringify({ like: drawn('like'), dislike: drawn('dislike') }));
        if (elements) {
            form.append('elements', JSON.stringify(elements));
        }

        const response = await fetch(`${base}/api/widget/${encodeURIComponent(key)}`, {
            method: 'POST', body: form, headers: { Accept: 'application/json' }, credentials: 'omit',
        });
        if (!response.ok) {
            const said = await response.json().catch(() => ({}));
            throw Object.assign(new Error(), { said: response.status < 500 || response.status === 503 ? said.message : null });
        }
    };

    card.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || send.disabled) {
            return;
        }
        busy = true;
        hold();
        say();
        refresh();
        try {
            await post();
            remember.set('localStorage', 'revisemy-name', name.value.trim());
            lines.replaceChildren();
            release();
            ask.hidden = true;
            done.hidden = false;
            widget.classList.add('sent');
            title.textContent = 'Thank you';
            done.textContent = key === DEMO ? 'That’s the whole thing. This one wasn’t sent.' : 'Your feedback was sent.';
            title.focus({ preventScroll: true });
            closing = setTimeout(close, 3000);
        } catch (error) {
            say(error.said || (picture ? 'That didn’t send. Try again.' : 'We couldn’t take a picture of this page, so nothing was sent.'));
        } finally {
            busy = false;
            if (pen === null) {
                release();
            }
            refresh();
            // Turning Send off while it worked dropped the focus.
            if (!ask.hidden) {
                send.focus({ preventScroll: true });
            }
        }
    });

    pill.addEventListener('click', () => (card.hidden ? open : close)());
    $('.close').addEventListener('click', close);
    // The site's own shortcuts shouldn't fire while someone types here, but
    // Escape closes the widget wherever the focus is.
    root.addEventListener('keydown', (event) => event.key === 'Escape' || event.stopPropagation());
    window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !card.hidden && !busy) {
            event.stopPropagation();
            close();
        }
    }, true);

    document.body.append(host);
}

if (key && !window.__reviseMyWidgetOn && wanted()) {
    window.__reviseMyWidgetOn = true;
    document.body ? start() : document.addEventListener('DOMContentLoaded', start);
}
