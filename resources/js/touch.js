// What a phone needs that CSS can't say on its own: where the keyboard is,
// and sheets a finger can pull. Nothing here runs for a mouse on a wide
// window: a handle only answers where its own classes turn touch-action off
// (`max-md:touch-none` on a sheet, `max-lg:touch-none` on the feedback drawer).

const root = document.documentElement;
const viewport = window.visualViewport;
const still = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// iOS lays the keyboard over the page without telling the layout. Say how much
// it covers and how much is left, so a sheet can sit on top of it
// (`--rm-keyboard`) and never grow taller than what shows (`--rm-visible`).
function keyboard() {
    // Pinched in, the visible part is small for another reason.
    const covered = viewport.scale > 1.01 ? 0 : Math.round(Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop));
    const was = window.rmKeyboard;
    window.rmKeyboard = covered > 1 ? covered : 0;
    root.style.setProperty('--rm-keyboard', `${window.rmKeyboard}px`);
    root.style.setProperty('--rm-visible', `${Math.round(viewport.height)}px`);
    if (was !== window.rmKeyboard) {
        window.dispatchEvent(new CustomEvent('rm-keyboard', { detail: { height: window.rmKeyboard } }));
    }
}

window.rmKeyboard = 0;
if (viewport) {
    viewport.addEventListener('resize', keyboard);
    viewport.addEventListener('scroll', keyboard);
    keyboard();
}

// A drag that moved must not also press the button it started or ended on.
// Only inside what was dragged: a tap somewhere else right after is its own.
function swallowClick(within) {
    const stop = (e) => {
        if (! within.contains(e.target)) return;
        e.stopPropagation();
        e.preventDefault();
    };
    window.addEventListener('click', stop, { capture: true, once: true });
    setTimeout(() => window.removeEventListener('click', stop, { capture: true }), 300);
}

// Follows one pointer from `down` until it lifts: `move(dy)` once it has gone
// further than a tap would, then `end(dy, speed)` with px per ms, down positive.
function follow(down, within, move, end) {
    let dragging = false;
    let dy = 0;
    let speed = 0;
    let last = { y: down.clientY, t: down.timeStamp };

    const onMove = (e) => {
        if (e.pointerId !== down.pointerId) return;
        dy = e.clientY - down.clientY;
        if (! dragging && Math.abs(dy) < 6) return;
        dragging = true;
        if (e.timeStamp > last.t) speed = (e.clientY - last.y) / (e.timeStamp - last.t);
        last = { y: e.clientY, t: e.timeStamp };
        move(dy);
    };
    const onEnd = (e) => {
        if (e.pointerId !== down.pointerId) return;
        window.removeEventListener('pointermove', onMove);
        window.removeEventListener('pointerup', onEnd);
        window.removeEventListener('pointercancel', onEnd);
        if (! dragging) return;
        swallowClick(within);
        end(dy, e.type === 'pointercancel' ? 0 : speed);
    };
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onEnd);
    window.addEventListener('pointercancel', onEnd);
}

// A bottom sheet ([data-sheet]) follows the finger down and, let go far enough
// or fast enough, leaves: it says `sheet-dismiss` and whoever owns it closes it.
function pullSheet(sheet, down) {
    follow(down, sheet, (dy) => {
        sheet.style.transition = 'none';
        // Up, it only gives a little.
        sheet.style.translate = `0 ${dy > 0 ? dy : dy / 6}px`;
    }, (dy, speed) => {
        const away = dy > Math.min(140, sheet.offsetHeight * 0.35) || (speed > 0.5 && dy > 24);
        const settle = () => {
            sheet.style.transition = '';
            sheet.style.translate = '';
        };
        sheet.style.transition = still() ? 'none' : 'translate 180ms cubic-bezier(0.2, 0.8, 0.2, 1)';
        sheet.style.translate = away ? '0 calc(100% + 2rem)' : '0 0';
        if (away) {
            sheet.dispatchEvent(new CustomEvent('sheet-dismiss', { bubbles: true }));
            // Still here a moment later (the close didn't go through): bring it back.
            setTimeout(() => sheet.isConnected && settle(), 1500);
        } else {
            setTimeout(settle, 200);
        }
    });
}

// The feedback drawer ([data-drawer], holding #rm-drawer) is part of the page,
// so pulling its head changes its height, and letting go rests it at closed,
// half or full: the three states `rmPanel` already knows.
function pullDrawer(aside, down) {
    const panel = window.Alpine?.store('rmPanel');
    const drawer = aside.querySelector('#rm-drawer');
    if (! panel || ! drawer) return;

    const from = panel.open ? drawer.offsetHeight : 0;
    const head = aside.offsetHeight - from;
    const full = aside.parentElement.clientHeight - head;
    const half = Math.min(full, window.innerHeight * 0.37, 23 * parseFloat(getComputedStyle(root).fontSize));
    let height = from;

    follow(down, aside, (dy) => {
        height = Math.max(0, Math.min(full, from - dy));
        aside.style.maxHeight = '100%';
        drawer.style.transition = 'none';
        drawer.style.setProperty('--rm-drawer', `${height}px`);
        if (! panel.open) panel.open = true;
    }, (dy, speed) => {
        const stops = [0, half, full];
        let rest;
        if (Math.abs(speed) > 0.5) {
            // A flick goes one stop on from where it started.
            const at = stops.reduce((best, stop, i) => (Math.abs(stop - from) < Math.abs(stops[best] - from) ? i : best), 0);
            rest = stops[Math.max(0, Math.min(2, at + (speed < 0 ? 1 : -1)))];
        } else {
            rest = stops.reduce((best, stop) => (Math.abs(stop - height) < Math.abs(best - height) ? stop : best));
        }
        panel.full = rest === full && full > half;
        panel.open = rest > 0;
        aside.style.maxHeight = '';
        drawer.style.transition = '';
        drawer.style.removeProperty('--rm-drawer');
    });
}

document.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'mouse' && e.button !== 0) return;
    const handle = e.target.closest?.('[data-sheet-handle]');
    if (! handle || getComputedStyle(handle).touchAction !== 'none') return;
    // Text is for selecting and typing in, wherever it sits.
    if (e.target.closest('input, textarea, select, [contenteditable]')) return;

    const drawer = handle.closest('[data-drawer]');
    if (drawer) return pullDrawer(drawer, e);
    const sheet = handle.closest('[data-sheet]');
    if (sheet) pullSheet(sheet, e);
});
