// Where a floating panel sits beside the thing it's about: to the right when it
// fits (or when there's more room there), else to the left, centred on it
// vertically, and always inside the window and under the review's header. Shared by the new-mark composer
// and the mark popover on the review page.
window.rmPlaceBeside = function (rect, panelWidth, panelHeight, gap = 12) {
    if (! rect || (rect.width < 1 && rect.height < 1)) {
        return null;
    }

    const spaceRight = window.innerWidth - rect.right;
    const right = spaceRight >= panelWidth + gap || spaceRight >= rect.left;
    let left = right ? rect.right + gap : rect.left - panelWidth - gap;
    let top = rect.top + rect.height / 2 - panelHeight / 2;

    left = Math.max(8, Math.min(left, window.innerWidth - panelWidth - 8));
    const header = document.querySelector('.rm-shell > header')?.getBoundingClientRect().bottom ?? 0;
    top = Math.max(8, Math.min(Math.max(top, header + 4), window.innerHeight - panelHeight - 8));

    return { left, top, origin: right ? 'left center' : 'right center' };
};

// Scroll the shot so an element sits in the middle of what a bottom sheet of
// the given height leaves showing (phones), or starts there when it's taller.
window.rmRevealAbove = function (el, sheetHeight) {
    if (! el) {
        return;
    }

    const scroller = el.closest('[data-shot-scroller]');
    if (! scroller) {
        return;
    }

    const rect = el.getBoundingClientRect();
    const top = Math.max(0, scroller.getBoundingClientRect().top) + 12;
    // The sheet sits on the keyboard when there is one (touch.js).
    const bottom = window.innerHeight - (window.rmKeyboard || 0) - sheetHeight - 12;

    if (rect.top >= top && rect.bottom <= bottom) {
        return;
    }

    scroller.scrollBy({
        top: rect.top - top - Math.max(0, (bottom - top - rect.height) / 2),
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
    });
};

// How wide a thin scrollbar is here: 0 where they float over the page (most
// Macs, phones). A pane takes it off its right padding, so what's inside stays
// centred with or without one.
const ruler = document.createElement('div');
ruler.style.cssText = 'position:absolute;top:-99px;width:50px;height:50px;overflow:scroll;scrollbar-width:thin';
document.documentElement.append(ruler);
document.documentElement.style.setProperty('--rm-bar', `${ruler.offsetWidth - ruler.clientWidth}px`);
ruler.remove();
