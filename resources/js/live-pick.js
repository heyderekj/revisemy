/**
 * The picker inside the Live view: the page's code as captured, framed on
 * the review (App\Support\LiveSnapshot). Hover outlines an element. A click
 * selects it, named by kind, with Mark and Wider (the part around it), each
 * with a key: M, W. A mark goes to the review as a message, and the review
 * makes it. Nothing on the page can be changed.
 *
 * Plain script, no imports: LiveSnapshot inlines it into the page under the
 * response's nonce. The page runs in an opaque origin, so messages go to '*'
 * and the review checks they came from its own frame.
 *
 * Selectors follow the capture's rules (CaptureSettleScript::COLLECTOR,
 * selectorFor), so a live pick names the element the shot's map names.
 */

(() => {
    const ATTRIBUTES = ['data-w-id', 'data-testid'];
    const send = (type, data = {}) => parent.postMessage({ source: 'rm-live', type, ...data }, '*');
    // Opened on its own there's no review to hear a pick, so the bar says so
    // instead of quietly closing.
    const framed = parent !== window;
    const readOnly = document.documentElement.hasAttribute('data-rm-preview-readonly');

    const isStableId = (id) => id.length > 0 && id.length < 64 && !/\d{4,}|^[a-f0-9-]{16,}$|^(ember|react|radix|headlessui|:r)/i.test(id);
    const unique = (selector, el) => {
        try {
            const found = document.querySelectorAll(selector);
            return found.length === 1 && found[0] === el;
        } catch (e) {
            return false;
        }
    };
    const segment = (el) => {
        const tag = el.tagName.toLowerCase();
        const parentEl = el.parentElement;
        if (!parentEl) {
            return tag;
        }
        const same = Array.from(parentEl.children).filter((c) => c.tagName === el.tagName);
        return same.length === 1 ? tag : tag + ':nth-of-type(' + (same.indexOf(el) + 1) + ')';
    };
    const handleOf = (node) => {
        if (node.id && isStableId(node.id)) {
            return '#' + CSS.escape(node.id);
        }
        for (const attr of ATTRIBUTES) {
            const value = node.getAttribute(attr);
            if (value) {
                return '[' + attr + '="' + CSS.escape(value) + '"]';
            }
        }
        return null;
    };
    const selectorFor = (el) => {
        const own = handleOf(el);
        if (own && unique(own, el)) {
            return own;
        }
        const parts = [];
        let node = el;
        while (node && node !== document.documentElement) {
            const anchor = node !== el ? handleOf(node) : null;
            if (anchor && unique(anchor, node)) {
                parts.unshift(anchor);
                break;
            }
            parts.unshift(segment(node));
            const candidate = parts.join(' > ');
            if (unique(candidate, el)) {
                return candidate;
            }
            node = node.parentElement;
        }
        return parts.join(' > ');
    };

    const boxOf = (el) => {
        const r = el.getBoundingClientRect();
        return { x: r.left + scrollX, y: r.top + scrollY, w: r.width, h: r.height };
    };
    const textOf = (el) => (el.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 200);

    // Our chrome lives in a shadow root so the page's CSS can't reach it.
    const host = document.createElement('div');
    host.setAttribute('data-rm-live', '');
    host.style.cssText = 'position:absolute;inset:0 auto auto 0;width:0;height:0;z-index:2147483647;';
    const root = host.attachShadow({ mode: 'closed' });
    root.innerHTML = `
        <style>
            .box { position: absolute; pointer-events: none; border-radius: 3px; box-sizing: border-box; }
            .hover { outline: calc(2px * var(--k)) solid rgba(59, 130, 246, .9); background: rgba(59, 130, 246, .08); }
            .picked { outline: calc(2px * var(--k)) solid #f5b400; background: rgba(245, 180, 0, .1); transition: left .18s var(--ease), top .18s var(--ease), width .18s var(--ease), height .18s var(--ease); }
            :host, .bar, .picked { --ease: cubic-bezier(.2, .8, .2, 1); }
            /* --k undoes the review's scale-to-fit, so the bar reads at full size. */
            :host { --k: 1; }
            .bar { position: absolute; display: flex; align-items: center; gap: 2px; padding: 3px; border-radius: 999px; background: #18181b; color: #fff;
                box-shadow: 0 8px 24px -6px rgba(0,0,0,.35), 0 0 0 1px rgba(255,255,255,.06) inset; font: 500 12px/1 system-ui, -apple-system, sans-serif; white-space: nowrap;
                opacity: 0; transform: translateY(4px) scale(calc(var(--k) * .96)); transform-origin: left bottom;
                transition: left .18s var(--ease), top .18s var(--ease), opacity .14s ease, transform .18s var(--ease); }
            .bar.in { opacity: 1; transform: scale(var(--k)); }
            .bar.below { transform-origin: left top; }
            .note { display: inline-flex; align-items: center; gap: 6px; padding: 0 12px 0 9px; height: 26px; }
            .note.ok svg { color: #f5b400; }
            .kind { padding: 0 8px 0 9px; color: rgba(255,255,255,.55); font-size: 11px; letter-spacing: .01em; }
            .bar button { all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; height: 26px; padding: 0 10px 0 8px; border-radius: 999px; color: #fff; transition: background .12s ease; }
            .bar button:hover, .bar button:focus-visible { background: rgba(255,255,255,.12); }
            .bar button.primary { background: #f5b400; color: #18181b; }
            .bar button.primary:hover { background: #ffc61a; }
            .bar svg { width: 14px; height: 14px; flex: none; fill: none; stroke: currentColor; stroke-width: 1.6; stroke-linecap: round; stroke-linejoin: round; }
            .bar kbd { font: inherit; font-size: 10px; opacity: .45; margin-left: 1px; }
            .bar button.primary kbd { opacity: .55; }
            [hidden] { display: none !important; }
        </style>
        <div class="box hover" hidden></div>
        <div class="box picked" hidden></div>
        <div class="bar" hidden></div>`;
    document.documentElement.appendChild(host);

    const [hoverBox, pickedBox, bar] = root.querySelectorAll('.hover, .picked, .bar');
    let picked = null;

    const place = (node, el) => {
        const b = boxOf(el);
        Object.assign(node.style, { left: b.x + 'px', top: b.y + 'px', width: b.w + 'px', height: b.h + 'px' });
        node.hidden = false;
    };
    const ours = (target) => target === host || host.contains(target);
    const pickable = (el) => el && el !== document.documentElement && el !== document.body && !ours(el);

    const ICONS = {
        mark: '<path d="M3.5 4.5a1.5 1.5 0 0 1 1.5-1.5h6a1.5 1.5 0 0 1 1.5 1.5v4.5a1.5 1.5 0 0 1-1.5 1.5H7.5L5 12.5v-2a1.5 1.5 0 0 1-1.5-1.5z"/>',
        wider: '<path d="M3 6.5V3h3.5M13 6.5V3H9.5M3 9.5V13h3.5M13 9.5V13H9.5"/>',
        done: '<path d="M3.5 8.5l3 3 6-7"/>',
    };
    const KINDS = { h1: 'Heading', h2: 'Heading', h3: 'Heading', h4: 'Heading', h5: 'Heading', h6: 'Heading', p: 'Paragraph', a: 'Link', button: 'Button',
        img: 'Image', picture: 'Image', svg: 'Icon', video: 'Video', li: 'List item', ul: 'List', ol: 'List', input: 'Field', textarea: 'Field', select: 'Field',
        label: 'Label', nav: 'Navigation', header: 'Header', footer: 'Footer', form: 'Form', table: 'Table', blockquote: 'Quote', span: 'Text', strong: 'Text', em: 'Text' };
    const ROLES = { button: 'Button', img: 'Image', link: 'Link', heading: 'Heading', tab: 'Tab' };
    const kindOf = (el) => ROLES[el.getAttribute('role')] || KINDS[el.tagName.toLowerCase()] || 'Box';

    let actions = [];
    // Follows the picked element: above it when there's room, below when not,
    // gliding from one pick to the next.
    // The review scales the page down to fit; k is the inverse, so the bar
    // and outlines stay at their real size on screen.
    let k = 1;
    const setScale = (scale) => {
        k = Math.min(3, Math.max(1, 1 / (Number(scale) || 1)));
        host.style.setProperty('--k', String(k));
        placeBar();
    };
    const placeBar = () => {
        if (!picked || bar.hidden) return;
        const b = boxOf(picked);
        const gap = 8 * k;
        // The bar scales from its bottom-left corner above, its top-left below.
        const above = b.y - gap - bar.offsetHeight * k >= scrollY + 4;
        bar.classList.toggle('below', !above);
        const top = above ? b.y - gap - bar.offsetHeight : b.y + b.h + gap;
        const left = Math.min(Math.max(4, b.x), scrollX + innerWidth - bar.offsetWidth * k - 4);
        Object.assign(bar.style, { left: left + 'px', top: top + 'px' });
    };
    // Each action: [icon, one-word label, run, primary?, key].
    const showBar = (list) => {
        clearTimeout(noteTimer);
        actions = list;
        const kind = document.createElement('span');
        kind.className = 'kind';
        kind.textContent = kindOf(picked);
        bar.replaceChildren(kind, ...list.map(([icon, label, run, primary, key]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.title = key ? label + ' (' + key.toUpperCase() + ')' : label;
            button.innerHTML = '<svg viewBox="0 0 16 16" aria-hidden="true">' + ICONS[icon] + '</svg>';
            button.append(label);
            if (key) button.insertAdjacentHTML('beforeend', '<kbd>' + key.toUpperCase() + '</kbd>');
            if (primary) button.className = 'primary';
            button.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); run(); });
            return button;
        }));
        const appearing = bar.hidden;
        bar.hidden = false;
        if (appearing) bar.classList.remove('in');
        placeBar();
        requestAnimationFrame(() => bar.classList.add('in'));
    };
    // What a selected element offers: Mark, and Wider when there's a part around it.
    const selectBar = () => showBar([
        ['mark', 'Mark', mark, true, 'm'],
        ...(pickable(picked.parentElement) ? [['wider', 'Wider', wider, false, 'w']] : []),
    ]);
    const wider = () => {
        if (!picked || !pickable(picked.parentElement)) return;
        picked = picked.parentElement;
        place(pickedBox, picked);
        selectBar();
    };

    const clear = () => {
        clearTimeout(noteTimer);
        picked = null;
        pickedBox.hidden = true;
        bar.hidden = true;
        bar.classList.remove('in');
    };

    // Says what happened in the bar for a moment, then lets go.
    let noteTimer = null;
    const note = (text, ok) => {
        const span = document.createElement('span');
        span.className = 'note' + (ok ? ' ok' : '');
        span.innerHTML = '<svg viewBox="0 0 16 16" aria-hidden="true">' + (ok ? ICONS.done : ICONS.mark) + '</svg>';
        span.append(text);
        actions = [];
        bar.replaceChildren(span);
        placeBar();
        clearTimeout(noteTimer);
        noteTimer = setTimeout(clear, ok ? 900 : 2600);
    };
    // A pick goes to the review, which makes the mark.
    const mark = () => {
        if (!picked) return;
        if (!framed) return note('Open Live from a review to mark this', false);
        send('pick', { selector: selectorFor(picked), box: boxOf(picked), text: textOf(picked) });
        note('Marked', true);
    };

    // What a pointer is on, looking past empty overlays: a link laid over a
    // whole card with nothing in it (aria-hidden, no words) would otherwise
    // take every click, as the screenshot's smallest-element pick never does.
    const overlay = (el) => el.getAttribute('aria-hidden') === 'true' && textOf(el) === '' && !el.querySelector('img, svg, video, picture, canvas');
    const targetAt = (e) => {
        if (!overlay(e.target)) return e.target;
        return document.elementsFromPoint(e.clientX, e.clientY).find((el) => !ours(el) && pickable(el) && !overlay(el)) || e.target;
    };

    document.addEventListener('mousemove', (e) => {
        const target = targetAt(e);
        if (readOnly || ours(e.target) || !pickable(target)) {
            hoverBox.hidden = true;
            return;
        }
        place(hoverBox, target);
    }, true);

    // Nothing on the page acts on a click: links don't go, buttons don't press.
    document.addEventListener('click', (e) => {
        if (ours(e.target)) return;
        e.preventDefault();
        e.stopPropagation();
        if (readOnly) return;
        const target = targetAt(e);
        if (!pickable(target)) return clear();
        picked = target;
        hoverBox.hidden = true;
        place(pickedBox, picked);
        selectBar();
    }, true);

    document.addEventListener('submit', (e) => e.preventDefault(), true);
    document.addEventListener('auxclick', (e) => e.preventDefault(), true);

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            clear();
        } else if (picked && !e.metaKey && !e.ctrlKey && !e.altKey) {
            const action = actions.find((a) => a[4] === e.key.toLowerCase());
            if (action) {
                e.preventDefault();
                action[2]();
            }
        }
    }, true);

    addEventListener('message', (e) => {
        if (e.source !== parent || !e.data || e.data.source !== 'rm-review') return;
        if (e.data.type === 'clear') clear();
        if (e.data.type === 'scale') setScale(e.data.value);
    });

    // Keep the picked outline and its bar on the element as the page moves.
    const follow = () => {
        if (!picked) return;
        place(pickedBox, picked);
        placeBar();
    };
    addEventListener('scroll', follow, { passive: true });
    addEventListener('resize', follow);

    const size = () => send('size', {
        width: document.documentElement.scrollWidth,
        height: Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0),
    });
    addEventListener('load', size);
    new ResizeObserver(size).observe(document.documentElement);
    size();
})();
