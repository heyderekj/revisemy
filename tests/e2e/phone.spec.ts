import { expect, Page, test } from '@playwright/test';
import { mcp, path, seedReview } from './support/app';

/**
 * The review on a phone, by touch: a finger scrolls and opens marks, Mark
 * turns the next drag or tap into one, and feedback stays compact beneath
 * the shot. Every test here runs on the phone project.
 */

async function shotBox(page: Page) {
    const shot = page.getByRole('img', { name: 'Screenshot 1' });
    await expect(shot).toBeVisible();
    return (await shot.boundingBox())!;
}

/** A one-finger drag, as real touch events (Playwright's touchscreen only taps). */
async function drag(page: Page, from: { x: number; y: number }, to: { x: number; y: number }, onStart?: () => Promise<void>) {
    const cdp = await page.context().newCDPSession(page);
    const point = (p: { x: number; y: number }) => [{ x: Math.round(p.x), y: Math.round(p.y) }];
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: point(from) });
    await onStart?.();
    for (let i = 1; i <= 8; i++) {
        const at = { x: from.x + ((to.x - from.x) * i) / 8, y: from.y + ((to.y - from.y) * i) / 8 };
        await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: point(at) });
    }
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await cdp.detach();
}

async function saveNote(page: Page, body: string) {
    const note = page.getByRole('dialog', { name: /Leave a note/ });
    await expect(note).toBeVisible();
    await note.getByRole('textbox', { name: 'Mark note' }).fill(body);
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();
}

test('a tap only marks once Mark is on, and a drag draws a box @phone', async ({ page }) => {
    const { review, api } = await seedReview('Thumbs');
    await page.goto(path(review.review_url));
    const box = await shotBox(page);

    // A stray tap on the shot leaves nothing behind.
    await page.touchscreen.tap(box.x + box.width * 0.5, box.y + box.height * 0.5);
    await page.waitForTimeout(400);
    await expect(page.getByRole('dialog', { name: /Leave a note/ })).toHaveCount(0);

    // Mark, then drag: a box mark.
    await page.getByRole('button', { name: 'Mark', exact: true }).tap();
    await expect(page.locator('[data-marking-hint]')).toBeVisible();
    await page.touchscreen.tap(box.x + box.width / 2, box.y + box.height + 20);
    await expect(page.getByRole('dialog', { name: /Leave a note/ })).toHaveCount(0);

    const lens = page.locator('[data-touch-lens]');
    await drag(page,
        { x: box.x + box.width * 0.1, y: box.y + box.height * 0.2 },
        { x: box.x + box.width * 0.5, y: box.y + box.height * 0.6 },
        async () => { await expect(lens).toBeVisible(); },
    );
    await expect(lens).toHaveCount(0);
    await expect(page.getByRole('textbox', { name: 'Mark note' })).not.toBeFocused();
    await saveNote(page, 'Hero copy is cramped.');

    const pins = (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins;
    expect(pins).toHaveLength(1);
    expect(pins[0].area.w).toBeGreaterThan(0.2);

    // Mark is off again after one mark.
    await expect(page.getByRole('button', { name: 'Mark', exact: true })).toBeVisible();
    await expect(page.locator('[data-marking-hint]')).toBeHidden();
});

test('the part you marked stays in view above the note @phone', async ({ page }) => {
    const { review } = await seedReview('In view');
    await page.setViewportSize({ width: 390, height: 420 });
    await page.goto(path(review.review_url));
    const box = await shotBox(page);

    await page.getByRole('button', { name: 'Mark', exact: true }).tap();
    await page.touchscreen.tap(box.x + box.width * 0.5, box.y + box.height * 0.8);
    const note = page.getByRole('dialog', { name: /Leave a note/ });
    await expect(note).toBeVisible();

    // Let the scroll finish: on its way up the mark passes through view either way.
    await page.waitForTimeout(700);
    const [mark, sheet, shot] = await Promise.all([page.locator('[data-pending-mark]'), note, page.locator('[data-shot-scroller]')].map((el) => el.boundingBox()));
    expect(mark!.y).toBeGreaterThanOrEqual(shot!.y);
    expect(mark!.y + mark!.height).toBeLessThanOrEqual(sheet!.y);
});

test('feedback expands beneath the screenshot and minimizes when a mark opens @phone', async ({ page }) => {
    const { review } = await seedReview('Pocket');
    await page.goto(path(review.review_url));
    const box = await shotBox(page);

    await page.getByRole('button', { name: 'Mark', exact: true }).tap();
    await page.touchscreen.tap(box.x + box.width * 0.7, box.y + box.height * 0.4);
    await saveNote(page, 'Price needs a period.');

    const feedback = page.getByRole('button', { name: 'Feedback', exact: true });
    const drawer = page.locator('#rm-drawer');
    await expect(feedback).toHaveAttribute('aria-expanded', 'false');

    // A pin on the screenshot opens its mark without expanding feedback.
    await page.getByRole('button', { name: 'Open mark M1' }).first().tap();
    const sheet = page.getByRole('dialog', { name: 'Mark M1' });
    await expect(sheet.getByText('Price needs a period.')).toBeVisible();
    const crop = sheet.getByRole('img', { name: 'Cropped screenshot focused on mark M1' });
    await expect(crop).toBeHidden();
    await sheet.getByText('Details', { exact: true }).tap();
    await expect(crop).toBeVisible();
    await sheet.getByText('Details', { exact: true }).tap();
    await expect(crop).toBeHidden();
    await expect(drawer).toBeHidden();
    await sheet.getByRole('button', { name: 'Close mark' }).last().tap();
    await expect(sheet).toBeHidden();

    await feedback.tap();
    await expect(feedback).toHaveAttribute('aria-expanded', 'true');
    await expect(drawer.getByRole('tab', { name: /^My marks/ })).toHaveAttribute('aria-selected', 'true');
    expect((await drawer.boundingBox())!.height).toBeLessThan(page.viewportSize()!.height / 2);
    await expect(page.getByRole('img', { name: 'Screenshot 1' })).toBeInViewport();
    await expect(page.getByRole('button', { name: 'Approve', exact: true })).toHaveCount(1);
    await drawer.getByText('Price needs a period.').tap();
    await expect(drawer).toBeHidden();
    await expect(sheet).toBeVisible();

    // The decision stays under the thumb.
    await sheet.getByRole('button', { name: 'Close mark' }).last().tap();
    await expect(feedback).toHaveAttribute('aria-expanded', 'false');
    await expect(page.getByRole('button', { name: 'Approve', exact: true })).toBeInViewport();
});

test('the open drawer can fill the screen and go back to half @phone', async ({ page }) => {
    const { review } = await seedReview('Full drawer');
    await page.goto(path(review.review_url));
    await shotBox(page);

    await page.getByRole('button', { name: 'Feedback', exact: true }).tap();
    const drawer = page.locator('#rm-drawer');
    const half = (await drawer.boundingBox())!.height;
    // The canvas tools step aside while the drawer is up.
    await expect(page.locator('[data-zoom-controls]')).toBeHidden();
    await expect(page.getByRole('button', { name: 'Mark', exact: true })).toBeHidden();

    await page.getByRole('button', { name: 'Fill the screen' }).tap();
    await expect.poll(async () => (await drawer.boundingBox())!.height).toBeGreaterThan(half * 1.5);
    await page.getByRole('button', { name: 'Show the screenshot' }).tap();
    await expect.poll(async () => Math.round((await drawer.boundingBox())!.height)).toBe(Math.round(half));

    await page.getByRole('button', { name: 'Feedback', exact: true }).tap();
    await expect(page.getByRole('button', { name: 'Mark', exact: true })).toBeVisible();
});

test('the phone shows the shot, not chrome @phone', async ({ page }) => {
    const { review } = await seedReview('Room to see');
    await page.goto(path(review.review_url));
    const box = await shotBox(page);

    await expect(page.locator('header time')).toHaveText(/Open until [A-Z][a-z]+ \d+/);
    await expect(page.locator('header time')).toBeInViewport();

    // The header and minimized feedback leave most of the viewport for the screenshot.
    const viewport = page.viewportSize()!;
    const header = (await page.locator('header').first().boundingBox())!;
    const feedback = (await page.getByRole('complementary', { name: 'Feedback' }).boundingBox())!;
    expect(viewport.height - header.height - feedback.height).toBeGreaterThan(viewport.height * 0.7);
    expect(box.y).toBeLessThan(header.height + 80);

    // Fields are 16px so the phone doesn't zoom in on them.
    await page.getByRole('button', { name: 'Mark', exact: true }).tap();
    await page.touchscreen.tap(box.x + box.width * 0.3, box.y + box.height * 0.3);
    const size = await page.getByRole('textbox', { name: 'Mark note' }).evaluate((el) => parseFloat(getComputedStyle(el).fontSize));
    expect(size).toBeGreaterThanOrEqual(16);
});

test('two fingers zoom the shot, never the page @phone', async ({ page }) => {
    const { review } = await seedReview('Pinch');
    await page.goto(path(review.review_url));
    const before = await shotBox(page);

    const cdp = await page.context().newCDPSession(page);
    const cx = before.x + before.width / 2;
    const cy = before.y + before.height / 2;
    const fingers = (spread: number) => [{ x: Math.round(cx - spread), y: Math.round(cy), id: 1 }, { x: Math.round(cx + spread), y: Math.round(cy), id: 2 }];
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: fingers(30) });
    for (let s = 40; s <= 90; s += 10) {
        await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: fingers(s) });
    }
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await cdp.detach();

    await expect.poll(async () => (await page.getByRole('img', { name: 'Screenshot 1' }).boundingBox())!.width).toBeGreaterThan(before.width * 2);
    expect(await page.evaluate(() => window.visualViewport?.scale ?? 1)).toBe(1);
    await expect(page.getByRole('dialog', { name: /Leave a note/ })).toHaveCount(0);
});

test('previous and next switch screenshots without opening the picker @phone', async ({ page }) => {
    const { review } = await seedReview('Three views', { shots: 3 });
    await page.goto(path(review.review_url));

    const previous = page.getByRole('button', { name: 'Previous screenshot' });
    const next = page.getByRole('button', { name: 'Next screenshot' });
    await expect(previous).toBeDisabled();
    await next.tap();
    await expect(page.getByRole('img', { name: 'Screenshot 2' })).toBeVisible();
    await expect(previous).toBeEnabled();
    await next.tap();
    await expect(page.getByRole('img', { name: 'Screenshot 3' })).toBeVisible();
    await expect(next).toBeDisabled();
    await previous.tap();
    await expect(page.getByRole('img', { name: 'Screenshot 2' })).toBeVisible();
});

test('the board reads one column at a time, and moves marks by its buttons @phone', async ({ page }) => {
    const { review, api } = await seedReview('Board in hand');
    const shot = (await (await api.get(`/api/reviews/${review.id}`)).json()).screenshots[0];
    for (const body of ['Logo is blurry.', 'Footer links are cramped.']) {
        await mcp(api, 'tools/call', { name: 'add_mark', arguments: { review_id: review.id, screenshot_id: shot.id, x: 0.5, y: 0.5, severity: 'must-fix', body } });
    }
    await mcp(api, 'tools/call', { name: 'decide_review', arguments: { review_id: review.id, decision: 'changes_requested' } });
    const pins = (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins;
    const logo = pins.find((p: any) => p.body === 'Logo is blurry.');
    await api.post(`/api/reviews/${review.id}/marks/resolve`, { data: { marks: [{ id: logo.id, status: 'resolved', note: 'Swapped in the SVG.' }] } });

    await page.goto(path(review.board_url));

    const reviewFixes = page.getByRole('button', { name: 'Review 1 fix' });
    const columns = page.getByRole('tablist', { name: 'Columns' });
    await expect(reviewFixes).toBeInViewport();
    const actionBounds = (await reviewFixes.boundingBox())!;
    const columnBounds = (await columns.boundingBox())!;
    expect(actionBounds.x).toBeGreaterThan(columnBounds.x + columnBounds.width);
    expect(Math.abs(actionBounds.y + actionBounds.height / 2 - columnBounds.y - columnBounds.height / 2)).toBeLessThan(2);

    // Tabs name the columns; the one in view is lit, and tapping another goes there.
    const tabs = page.locator('[data-col-tab]');
    await expect(tabs.first()).toHaveAttribute('aria-selected', 'true');
    await tabs.filter({ hasText: 'Resolved' }).tap();
    await expect(tabs.filter({ hasText: 'Resolved' })).toHaveAttribute('aria-selected', 'true');
    const card = page.getByText('Logo is blurry.').first();
    await expect(card).toBeInViewport();

    // Swipe back, then a tap still opens the card: a drag never swallows the next tap.
    await tabs.first().tap();
    await tabs.filter({ hasText: 'Resolved' }).tap();
    await card.tap();
    const footer = page.locator('[data-sheet-actions]');
    await expect(footer.getByRole('button', { name: 'Verify' })).toBeInViewport();
    await footer.getByRole('button', { name: 'Verify' }).tap();
    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).loop.verified_count).toBe(1);
});

test('a full drawer on a short phone keeps its own controls on top @phone', async ({ page }) => {
    const { review } = await seedReview('Short phone', { shots: 2 });
    await page.setViewportSize({ width: 390, height: 664 });
    await page.goto(path(review.review_url));
    await shotBox(page);

    await page.getByRole('button', { name: 'Feedback', exact: true }).tap();
    await page.getByRole('button', { name: 'Fill the screen' }).tap();
    // The picture is put away: its picker and pins used to sit on the list and take its taps.
    await expect(page.locator('[data-canvas-toolbar]')).toBeHidden();
    await page.getByRole('button', { name: 'Show the screenshot' }).tap();
    await expect(page.locator('[data-canvas-toolbar]')).toBeVisible();
    await expect(page.getByRole('img', { name: 'Screenshot 1' })).toBeInViewport();
});

/**
 * A drag at a finger's pace that comes to rest before it lifts. `drag` is over
 * in an instant, which Chromium reads as a fling, and it drops the next tap
 * to stop one.
 */
async function pull(page: Page, from: { x: number; y: number }, by: number) {
    const cdp = await page.context().newCDPSession(page);
    const at = (y: number) => [{ x: Math.round(from.x), y: Math.round(y) }];
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: at(from.y) });
    for (let i = 1; i <= 8; i++) {
        await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: at(from.y + (by * i) / 8) });
        await page.waitForTimeout(30);
    }
    await page.waitForTimeout(150);
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await cdp.detach();
    // Let what was pulled come to rest.
    await page.waitForTimeout(350);
}

test('the drawer follows a pull on its head, resting at half, full and closed @phone', async ({ page }) => {
    const { review } = await seedReview('Pull the drawer');
    await page.goto(path(review.review_url));
    await shotBox(page);

    const toggle = page.getByRole('button', { name: 'Feedback', exact: true });
    const drawer = page.locator('#rm-drawer');
    const head = async () => {
        const box = (await toggle.boundingBox())!;
        return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
    };
    const pullHead = async (by: number) => pull(page, await head(), by);
    const viewport = page.viewportSize()!;

    // Up a little: half. A drag is not a tap, so the toggle doesn't also fire.
    await pullHead(-viewport.height * 0.3);
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('button', { name: 'Fill the screen' })).toBeVisible();
    const half = (await drawer.boundingBox())!.height;
    expect(half).toBeLessThan(viewport.height / 2);

    // Up again: full, with the picture put away.
    await pullHead(-viewport.height * 0.4);
    await expect(page.getByRole('button', { name: 'Show the screenshot' })).toBeVisible();
    await expect.poll(async () => (await drawer.boundingBox())!.height).toBeGreaterThan(half * 1.5);

    // Down a little: back to half. Down again: closed.
    await pullHead(viewport.height * 0.35);
    await expect(page.getByRole('button', { name: 'Fill the screen' })).toBeVisible();
    await expect.poll(async () => Math.round((await drawer.boundingBox())!.height)).toBe(Math.round(half));
    await pullHead(viewport.height * 0.3);
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(drawer).toBeHidden();

    // A tap still opens it.
    await toggle.tap();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
});

test('a pull down puts a mark or a note away, and a short one springs back @phone', async ({ page }) => {
    const { review, api } = await seedReview('Pull away');
    await page.goto(path(review.review_url));
    const box = await shotBox(page);

    await page.getByRole('button', { name: 'Mark', exact: true }).tap();
    await page.touchscreen.tap(box.x + box.width * 0.6, box.y + box.height * 0.4);
    await saveNote(page, 'Kerning is off.');
    await page.getByRole('button', { name: 'Open mark M1' }).first().tap();
    const sheet = page.getByRole('dialog', { name: 'Mark M1' });
    await expect(sheet).toBeVisible();

    const grip = async (el: typeof sheet) => {
        const b = (await el.boundingBox())!;
        return { x: b.x + b.width / 2, y: b.y + 8 };
    };
    // A nudge isn't enough.
    let from = await grip(sheet);
    await pull(page, from, 30);
    await expect(sheet).toBeVisible();
    await expect(sheet).toBeInViewport({ ratio: 0.95 });

    from = await grip(sheet);
    await pull(page, from, 220);
    await expect(sheet).toHaveCount(0);

    // A note being written goes the same way, and leaves no mark.
    await page.getByRole('button', { name: 'Mark', exact: true }).tap();
    await page.touchscreen.tap(box.x + box.width * 0.3, box.y + box.height * 0.6);
    const note = page.getByRole('dialog', { name: /Leave a note/ });
    await expect(note).toBeVisible();
    await page.waitForTimeout(400);
    from = await grip(note);
    await pull(page, from, 220);
    await expect(note).toHaveCount(0);
    expect((await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins).toHaveLength(1);
});

test('the note sits on the keyboard, with the marked part still in view @phone', async ({ page }) => {
    const { review } = await seedReview('Keyboard');
    await page.goto(path(review.review_url));
    const box = await shotBox(page);

    await page.getByRole('button', { name: 'Mark', exact: true }).tap();
    await page.touchscreen.tap(box.x + box.width * 0.5, box.y + box.height * 0.5);
    const note = page.getByRole('dialog', { name: /Leave a note/ });
    await expect(note).toBeVisible();

    // An iPhone's keyboard: the window keeps its height, and less of it shows.
    const visible = await page.evaluate(() => {
        const height = Math.round(window.innerHeight * 0.58);
        Object.defineProperty(window.visualViewport, 'height', { get: () => height, configurable: true });
        window.visualViewport!.dispatchEvent(new Event('resize'));
        return height;
    });
    await page.waitForTimeout(700);
    const [sheet, mark] = await Promise.all([note.boundingBox(), page.locator('[data-pending-mark]').boundingBox()]);
    expect(Math.round(sheet!.y + sheet!.height)).toBeLessThanOrEqual(visible);
    expect(sheet!.y).toBeGreaterThan(0);
    expect(mark!.y + mark!.height).toBeLessThanOrEqual(sheet!.y);

    // Keyboard away: back on the bottom edge.
    await page.evaluate(() => {
        delete (window.visualViewport as any).height;
        window.visualViewport!.dispatchEvent(new Event('resize'));
    });
    await expect.poll(async () => { const b = (await note.boundingBox())!; return Math.round(b.y + b.height); }).toBe(page.viewportSize()!.height);
});

test('small controls answer across a fingertip, and fields never make the phone zoom @phone', async ({ page }) => {
    const { review } = await seedReview('Fingertips');
    await page.goto(path(review.review_url));
    await shotBox(page);

    // Each looks as small as it did, and takes a tap from 44px of height.
    for (const name of ['Share', 'Zoom in', 'ReviseMy home']) {
        const control = page.getByRole(name === 'ReviseMy home' ? 'link' : 'button', { name, exact: true }).first();
        const box = (await control.boundingBox())!;
        expect(box.height, name).toBeLessThan(44);
        const reach = await control.evaluate((el) => {
            const r = el.getBoundingClientRect();
            const x = r.left + r.width / 2;
            const mid = r.top + r.height / 2;
            return [mid - 21, mid + 21].every((y) => y < 0 || el.contains(document.elementFromPoint(x, y)) || document.elementFromPoint(x, y) === el);
        });
        expect(reach, name).toBe(true);
    }

    for (const url of ['/new', '/widget', '/']) {
        await page.goto(url);
        const small = await page.evaluate(() => [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), textarea, select')]
            .filter((el) => parseFloat(getComputedStyle(el).fontSize) < 16)
            .map((el) => el.getAttribute('name') || el.getAttribute('aria-label') || el.tagName));
        expect(small, url).toEqual([]);
    }
});
