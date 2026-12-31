import css from '../css/widget.css?inline';

/*
 * The feedback widget a site loads with one script tag:
 *
 *   <script src="https://revisemy.com/widget.js" data-key="w_…" async></script>
 *
 * Open it, circle something on the page, say Like or Don't like, send. It
 * goes to the owner's reviews with a picture of what was on the screen
 * (App\Services\WidgetInbox).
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
    pen: '<path d="M4 20l1-4L16.5 4.5a2.1 2.1 0 0 1 3 3L8 19l-4 1z"/>',
    like: '<path d="M7 10v11H4a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h3zm0 0l4-7a2.5 2.5 0 0 1 2.5 2.9L13 9h6a2 2 0 0 1 2 2.3l-1.2 8A2 2 0 0 1 17.8 21H7"/>',
    dislike: '<path d="M17 14V3h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1h-3zm0 0l-4 7a2.5 2.5 0 0 1-2.5-2.9L11 15H5a2 2 0 0 1-2-2.3l1.2-8A2 2 0 0 1 6.2 3H17"/>',
    close: '<path d="M6 6l12 12M18 6L6 18"/>',
    undo: '<path d="M9 14L4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3"/>',
};
const icon = (name) => `<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name]}</svg>`;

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
            <button type="button" class="pill">${icon('pen')}Feedback</button>
            <div class="sheet" hidden aria-hidden="true"><svg></svg></div>
            <form class="card" role="dialog" aria-label="Feedback" hidden>
                <div class="head">
                    <div>
                        <h2 tabindex="-1">What do you think?</h2>
                        <p class="hint">Circle what you mean on the page.</p>
                    </div>
                    <button type="button" class="close" aria-label="Close">${icon('close')}</button>
                </div>
                <div class="ask">
                    <div class="feelings">
                        <button type="button" data-feeling="like" aria-pressed="false">${icon('like')}Like</button>
                        <button type="button" data-feeling="dislike" aria-pressed="false">${icon('dislike')}Don’t like</button>
                    </div>
                    <div class="more" hidden>
                        <textarea rows="2" maxlength="2000" aria-label="Your note"></textarea>
                        <input type="text" maxlength="40" autocomplete="name" placeholder="Your name (optional)" aria-label="Your name (optional)">
                    </div>
                    <p class="problem" role="alert" hidden></p>
                    <div class="foot" hidden>
                        <button type="button" class="undo" hidden>${icon('undo')}Undo line</button>
                        <button type="submit" class="send" hidden>Send</button>
                    </div>
                </div>
            </form>
        </div>`;

    // The tokens are written for a page. Here the page is the shadow host.
    const styles = css.replace(/:root\b/g, ':host').replace(/\.dark(?=\s*\{)/g, ':host(.dark)');
    try {
        const sheet = new CSSStyleSheet();
        sheet.replaceSync(styles);
        root.adoptedStyleSheets = [sheet];
    } catch {
        root.prepend(Object.assign(document.createElement('style'), { textContent: styles }));
    }

    const night = matchMedia('(prefers-color-scheme: dark)');
    const dress = () => host.classList.toggle('dark', night.matches);
    night.addEventListener?.('change', dress);
    dress();

    const $ = (selector) => root.querySelector(selector);
    const [widget, pill, sheet, card, title, hint, ask, more, note, name, problem, foot, undo, send] = [
        '.widget', '.pill', '.sheet', '.card', 'h2', '.hint', '.ask', '.more', 'textarea', 'input', '.problem', '.foot', '.undo', '.send',
    ].map($);
    const lines = $('.sheet svg');
    const feelings = [...root.querySelectorAll('[data-feeling]')];

    let strokes = [];
    let line = null;
    let feeling = null;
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
        feelings.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.feeling === feeling)));
        more.hidden = send.hidden = feeling === null;
        undo.hidden = strokes.length === 0;
        foot.hidden = undo.hidden && send.hidden;
        note.placeholder = feeling === 'like' ? 'What works? (optional)' : 'What’s off? (optional)';
        send.disabled = busy;
        send.textContent = busy ? 'Sending…' : 'Send';
    };

    // Loaded when it's first opened. A page that won't let it load, or one
    // the browser can't draw, is said so when someone sends.
    let tools = null;
    const load = () => tools ??= new Promise((resolve, reject) => {
        const tag = document.createElement('script');
        tag.src = `${base}/widget/picture.js`;
        tag.onload = () => (window.__reviseMyWidget ? resolve(window.__reviseMyWidget) : reject(new Error('blocked')));
        tag.onerror = () => { tools = null; reject(new Error('blocked')); };
        document.head.append(tag);
    });

    /*
     * The page can't scroll while the widget is open, so the picture can be
     * taken as soon as they choose, while they type.
     */
    const take = () => {
        picture ??= load().then((tool) => tool.take({ ...size, skip: (node) => node === host }));
        picture.catch(() => { picture = null; });

        return picture;
    };

    const open = () => {
        clearTimeout(closing);
        size = {
            width: document.documentElement.clientWidth, height: window.innerHeight,
            scrollX: window.scrollX, scrollY: window.scrollY,
        };
        [strokes, line, feeling, picture, busy] = [[], null, null, null, false];
        lines.replaceChildren();
        note.value = '';
        title.textContent = 'What do you think?';
        hint.textContent = 'Circle what you mean on the page.';
        ask.hidden = false;
        say();
        refresh();
        pill.hidden = true;
        sheet.hidden = card.hidden = false;
        title.focus({ preventScroll: true });
        load().catch(() => {});
    };

    const close = () => {
        clearTimeout(closing);
        sheet.hidden = card.hidden = true;
        pill.hidden = false;
        widget.classList.remove('drawing');
        pill.focus({ preventScroll: true });
    };

    const point = (event) => [event.clientX, event.clientY];
    const draw = () => line.shapes.forEach((shape) => shape.setAttribute('points', line.points.map((at) => at.join()).join(' ')));

    sheet.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || !event.isPrimary || busy || ask.hidden) {
            return;
        }
        event.preventDefault();
        root.activeElement?.blur();
        try { sheet.setPointerCapture(event.pointerId); } catch { /* already up */ }
        const shapes = ['edge', 'ink'].map((kind) => {
            const shape = document.createElementNS(SVG, 'polyline');
            shape.setAttribute('class', kind);
            lines.append(shape);

            return shape;
        });
        line = { points: [point(event)], shapes };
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
    const hold = (event) => {
        if (!card.hidden && !event.composedPath().includes(note)) {
            event.preventDefault();
        }
    };
    window.addEventListener('wheel', hold, { passive: false });
    window.addEventListener('touchmove', hold, { passive: false });
    window.addEventListener('resize', () => {
        // A phone's keyboard changes the height, not the width.
        if (!card.hidden && !busy && !ask.hidden && document.documentElement.clientWidth !== size.width) {
            close();
        }
    });

    undo.addEventListener('click', () => {
        strokes.pop()?.shapes.forEach((shape) => shape.remove());
        refresh();
        if (undo.hidden) {
            (feeling === null ? title : note).focus({ preventScroll: true });
        }
    });

    feelings.forEach((button) => button.addEventListener('click', () => {
        if (busy) {
            return;
        }
        feeling = button.dataset.feeling;
        say();
        refresh();
        take().catch(() => {});
    }));

    // Every line keeps its share of the 400 points the server takes.
    const drawn = () => strokes.map(({ points }) => {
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
        form.append('feeling', feeling);
        form.append('note', note.value.trim());
        form.append('name', name.value.trim());
        form.append('page', location.origin + location.pathname);
        form.append('picture', blob, 'page.jpg');
        form.append('dpr', String(dpr));
        form.append('strokes', JSON.stringify(drawn()));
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
        if (busy || feeling === null) {
            return;
        }
        busy = true;
        say();
        refresh();
        try {
            await post();
            remember.set('localStorage', 'revisemy-name', name.value.trim());
            lines.replaceChildren();
            sheet.hidden = true;
            ask.hidden = true;
            title.textContent = 'Thank you';
            hint.textContent = key === DEMO ? 'That’s the whole thing. This one wasn’t sent.' : 'Your feedback was sent.';
            title.focus({ preventScroll: true });
            closing = setTimeout(close, 3000);
        } catch (error) {
            say(error.said || (picture ? 'That didn’t send. Try again.' : 'We couldn’t take a picture of this page, so nothing was sent.'));
        } finally {
            busy = false;
            refresh();
            // Turning Send off while it worked dropped the focus.
            if (!ask.hidden) {
                send.focus({ preventScroll: true });
            }
        }
    });

    pill.addEventListener('click', open);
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
