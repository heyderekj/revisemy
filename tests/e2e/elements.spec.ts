import { expect, Page, test } from '@playwright/test';
import { mcp, path, seedReview, FIXTURE_SIZES } from './support/app';

/** A point on the fixture shot (1200×800), in page coordinates. */
async function at(page: Page, x: number, y: number) {
    const shot = page.getByRole('img', { name: 'Screenshot 1' });
    await expect(shot).toBeVisible();
    const box = (await shot.boundingBox())!;
    return { x: box.x + (x / 1200) * box.width, y: box.y + (y / 800) * box.height };
}

/** The brief floats over the top of the shot; put it away first, and wait for the element list. */
async function open(page: Page, url: string) {
    await page.goto(path(url));
    // The element list has loaded once Snap is offered (on a phone it comes up with Mark).
    await expect(page.locator('[data-pick-toggle]')).not.toHaveCSS('display', 'none');
    // On a phone the brief starts folded to one line, so there's nothing to hide.
    const hide = page.getByRole('button', { name: 'Hide', exact: true });
    if (await hide.isVisible()) {
        await hide.click();
        await expect(hide).toBeHidden();
    }
}

async function pins(api: any, id: string) {
    return (await (await api.get(`/api/reviews/${id}`)).json()).work_packets.pins;
}

test('a click marks the element under it, and the agent is told which', async ({ page }) => {
    const { review, api } = await seedReview('Element marks', { elements: true });
    await open(page, review.review_url);

    // Hovering the button outlines it and names it.
    const button = await at(page, 200, 230);
    await page.mouse.move(button.x, button.y);
    await expect(page.locator('[data-element-hover]')).toContainText('Button · Buy now · 200 × 60');

    // A click on its label picks the button, not the words inside it.
    await page.mouse.click(button.x, button.y);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await expect(note).toBeVisible();
    // The note starts bare: what it's on waits behind the dots.
    await expect(note.locator('[data-element-chip]')).toBeHidden();
    await note.getByRole('button', { name: 'More options' }).click();
    await expect(note.locator('[data-element-chip]')).toContainText('Button');
    await note.getByText('Inspect').click();
    await expect(note.locator('[data-element-inspect]')).toContainText('200 × 60');
    await expect(note.locator('[data-element-inspect]')).toContainText('#2563eb');
    await note.getByRole('button', { name: /Reference Background #2563eb/ }).click();
    await note.getByText('More properties', { exact: true }).click();
    await note.getByRole('button', { name: 'Reference Line height 24px' }).click();
    await expect(note.locator('[aria-label="Referenced elements"]').getByRole('button', { name: /Remove reference to Background/ })).toBeVisible();

    // Wider steps out to the hero around it.
    await note.getByRole('button', { name: 'Wider' }).click();
    await expect(note.locator('[data-element-chip]')).toContainText('Box');

    await note.getByRole('textbox', { name: 'Mark note' }).fill('The hero needs more air.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();
    await page.locator('#fb-mark-' + (await pins(api, review.id))[0].id).getByRole('button').click();
    await page.getByRole('dialog', { name: 'Mark M1' }).getByText('Details', { exact: true }).click();
    await expect(page.getByRole('dialog', { name: 'Mark M1' }).locator('[data-element-chip]')).toContainText('Box');

    const [pin] = await pins(api, review.id);
    expect(pin.element).toMatchObject({ selector: '#hero', kind: 'Box', via: 'picked', box: { x: 60, y: 60, w: 600, h: 300 } });
    expect(pin.area).toMatchObject({ x: 0.05, y: 0.075, w: 0.5, h: 0.375 });
    expect(pin.body).toBe('The hero needs more air.');
    expect(pin.element_references).toMatchObject([{ selector: '#buy', property: { label: 'Background', value: '#2563eb' } }, { selector: '#buy', property: { label: 'Line height', value: '24px' } }]);

    const mark = page.getByRole('dialog', { name: 'Mark M1' });
    await mark.getByText('Inspect', { exact: true }).click();
    await mark.getByRole('button', { name: /Reference Size/ }).click();
    const chip = mark.locator('[aria-label="Referenced elements"]').getByRole('button', { name: /Remove reference to Size/ });
    await expect(chip).toBeVisible();
    await chip.click();
    await expect(chip).toHaveCount(0);
    await mark.getByRole('button', { name: /Reference Size/ }).click();
    await mark.getByPlaceholder('Reply…').fill('Keep the button as it is.');
    await mark.getByRole('button', { name: 'Reply', exact: true }).click();
    await expect.poll(async () => (await pins(api, review.id))[0].comments[0]?.element_references)
        .toMatchObject([{ selector: '#hero', property: { label: 'Size', value: '600 × 300 px' } }]);
});

test('Alt-click drops a spot, a drag matches what it covers, and Snap off keeps clicks free', async ({ page }) => {
    const { review, api } = await seedReview('Element spots', { elements: true });
    await open(page, review.review_url);
    const note = page.getByRole('dialog', { name: 'Leave a note' });

    // Alt-click: a spot, tied to nothing.
    const heading = await at(page, 300, 124);
    await page.keyboard.down('Alt');
    await page.mouse.click(heading.x, heading.y);
    await page.keyboard.up('Alt');
    await expect(note).toBeVisible();
    await expect(note.locator('[data-pending-element]')).toHaveCount(0);
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Spot');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    // A drag close around the button is matched to it, box kept as drawn.
    const from = await at(page, 96, 196);
    const to = await at(page, 304, 264);
    await page.mouse.move(from.x, from.y);
    await page.mouse.down();
    await page.mouse.move(to.x, to.y, { steps: 6 });
    await page.mouse.up();
    await expect(note.locator('[data-element-chip]')).toContainText('Button');
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Drawn');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    // Snap off: a click on the heading is a plain spot.
    await page.locator('[data-pick-toggle]').click();
    await expect(page.locator('[data-pick-toggle]')).toHaveAttribute('aria-pressed', 'false');
    const free = await at(page, 450, 124);
    await page.mouse.click(free.x, free.y);
    await expect(note).toBeVisible();
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Free');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    const byBody = Object.fromEntries((await pins(api, review.id)).map((p: any) => [p.body, p]));
    expect(byBody.Spot.element).toBeNull();
    expect(byBody.Drawn.element).toMatchObject({ selector: '#buy', via: 'matched' });
    expect(byBody.Free.element).toBeNull();
});

test('a tap on a phone marks the element under it @phone', async ({ page }) => {
    const { review, api } = await seedReview('Element tap', { elements: true });
    await open(page, review.review_url);

    // A tap marks only once Mark is on, so scrolling never leaves marks behind.
    await page.getByRole('button', { name: 'Mark', exact: true }).tap();
    const button = await at(page, 200, 230);
    await page.touchscreen.tap(button.x, button.y);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await expect(note).toBeVisible();
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Bigger tap target.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    expect((await pins(api, review.id))[0].element).toMatchObject({ selector: '#buy', via: 'picked' });
});

test('a part is moved by pointing at where it goes, and the agent is told', async ({ page }) => {
    const { review, api } = await seedReview('Move a part', { elements: true });
    await open(page, review.review_url);

    const button = await at(page, 200, 230);
    await page.mouse.click(button.x, button.y);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await note.locator('[data-ask-button]').click();
    await note.getByRole('button', { name: 'Move', exact: true }).click();

    // The note steps aside; the line follows the pointer to the heading's top half.
    await expect(note).toBeHidden();
    const heading = await at(page, 300, 110);
    await page.mouse.move(heading.x, heading.y);
    await expect(page.locator('[data-drop-line]')).toContainText('Above Heading “Plans for every team”');

    // Escape goes back to the note, not out of it.
    await page.keyboard.press('Escape');
    await expect(note).toBeVisible();
    await note.locator('[data-ask-button]').click();
    await note.getByRole('button', { name: 'Move', exact: true }).click();
    await expect(note).toBeHidden();
    await page.mouse.click(heading.x, heading.y);
    await expect(note.locator('[data-pending-move]')).toContainText('Move it above Heading “Plans for every team”');
    await expect(page.locator('[data-mark-drawing] path').first()).toHaveAttribute('d', /^M/);

    // No words needed.
    await expect(note.getByRole('textbox', { name: 'Mark note' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(note).toBeHidden();
    await expect.poll(async () => (await pins(api, review.id))[0]).toMatchObject({
        body: 'Move this above Heading “Plans for every team”.',
        element: { selector: '#buy' },
        ask: { do: 'move', place: 'above', to: { selector: '#hero > h1' } },
    });
});

/** Swap the tool in the slot for another from its fan. */
async function takeUp(page: Page, tool: string) {
    await page.locator('[data-tool-slot]').click();
    await page.getByRole('menuitem', { name: tool, exact: true }).click();
    // What catches a press beside the fan goes a moment after it, and a test clicks faster than a person.
    await expect(page.locator('[data-fan-scrim]')).toBeHidden();
}

test('the slot fans the other tools out, and the one picked takes it', async ({ page }) => {
    const { review } = await seedReview('Fan of tools', { elements: true });
    await open(page, review.review_url);
    const slot = page.locator('[data-tool-slot]');
    const note = page.getByRole('dialog', { name: 'Leave a note' });

    await expect(slot).toHaveText('Point');
    await slot.click();
    await expect(page.locator('#rm-tool-fan > :not([inert]) > :last-child')).toHaveText(['Several', 'Move', 'Put inside', 'Match', 'Size', 'Draw']);

    // A press beside it only puts it away.
    const button = await at(page, 200, 230);
    await page.mouse.click(button.x, button.y);
    await expect(slot).toHaveAttribute('aria-expanded', 'false');
    await expect(note).toBeHidden();

    // By keyboard: up opens it on the nearest, Enter takes it, Escape leaves the tool alone.
    await slot.press('ArrowUp');
    await expect(page.getByRole('menuitem', { name: 'Several' })).toBeFocused();
    await page.keyboard.press('ArrowUp');
    await expect(page.getByRole('menuitem', { name: 'Move' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(slot).toHaveText('Move');
    await expect(slot).toBeFocused();
    await slot.press('ArrowUp');
    await expect(page.getByRole('menuitem', { name: 'Point' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(slot).toHaveAttribute('aria-expanded', 'false');
    await expect(slot).toHaveText('Move');
});

test('one note covers several parts, in the order they were clicked', async ({ page }) => {
    const { review, api } = await seedReview('Several parts', { elements: true });
    await open(page, review.review_url);

    await takeUp(page, 'Several');
    for (const [x, y] of [[200, 230], [300, 120]]) {
        const part = await at(page, x, y);
        await page.mouse.click(part.x, part.y);
    }
    await expect(page.locator('[data-drawn-part]')).toHaveCount(2);
    await page.getByRole('button', { name: 'Write a note' }).click();

    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await expect(note.locator('[data-pending-parts]')).toContainText('2 parts');
    await note.locator('[data-ask-button]').click();
    await note.getByRole('button', { name: 'In order' }).click();
    await expect(note.locator('[data-ask-button]')).toHaveText('In order');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    await expect.poll(async () => (await pins(api, review.id))[0]).toMatchObject({
        body: 'Put these in this order: 1. Button “Buy now”, 2. Heading “Plans for every team”.',
        ask: { do: 'order' },
        parts: [{ selector: '#buy' }, { selector: '#hero > h1' }],
    });
    await expect(page.locator('[data-drawn-part]')).toHaveCount(2);
});

test('the Match tool goes straight from the part to the one it should look like', async ({ page }) => {
    const { review, api } = await seedReview('Same look', { elements: true });
    await open(page, review.review_url);

    // Match first: the press that picks the button must not also pick its match.
    await takeUp(page, 'Match');
    const [button, heading] = [await at(page, 200, 230), await at(page, 300, 120)];
    await page.mouse.click(button.x, button.y);
    await expect(page.locator('[data-placing-hint]')).toContainText('Click the one it should look like');
    await page.mouse.click(heading.x, heading.y);

    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await expect(note.locator('[data-pending-move]')).toContainText('Make it look like Heading “Plans for every team”');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect.poll(async () => (await pins(api, review.id))[0]).toMatchObject({
        body: 'Make this look like Heading “Plans for every team”.',
        ask: { do: 'match', to: { selector: '#hero > h1' } },
    });
});

test('a part is pulled to the size the person means', async ({ page }) => {
    const { review, api } = await seedReview('Pull to size', { elements: true });
    await open(page, review.review_url);

    await takeUp(page, 'Size');
    const button = await at(page, 200, 230);
    await page.mouse.click(button.x, button.y);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    const handle = page.getByRole('button', { name: 'Pull to the size you mean' });
    await expect(handle).toBeVisible();

    // The button is 200 by 60 from (100, 200): half again as big ends at (400, 290).
    const [from, to] = [await at(page, 300, 260), await at(page, 400, 290)];
    await page.mouse.move(from.x, from.y);
    await page.mouse.down();
    await page.mouse.move(to.x, to.y, { steps: 4 });
    await page.mouse.up();
    await expect(note.locator('[data-ask-button]')).toHaveText('Bigger');
    await expect(note.locator('[data-pending-scale]')).toContainText('150%');
    await note.getByRole('button', { name: 'Save mark' }).click();

    await expect.poll(async () => (await pins(api, review.id))[0]).toMatchObject({
        body: 'Make this bigger, about 150% of the size it is now.',
        ask: { do: 'bigger', scale: 150 },
    });
});

test('a drawing keeps its lines and says what it goes over', async ({ page }) => {
    const { review, api } = await seedReview('Draw on it', { elements: true });
    await open(page, review.review_url);

    await takeUp(page, 'Draw');
    const [from, by, to] = [await at(page, 200, 230), await at(page, 420, 190), await at(page, 300, 124)];
    await page.mouse.move(from.x, from.y);
    await page.mouse.down();
    await page.mouse.move(by.x, by.y, { steps: 5 });
    await page.mouse.move(to.x, to.y, { steps: 5 });
    await page.mouse.up();
    await page.keyboard.press('Enter');

    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await expect(note.locator('[data-pending-parts]')).toContainText('over Button, Heading');
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Bring these closer together.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    await expect.poll(async () => (await pins(api, review.id))[0]).toMatchObject({ drawn: true, parts: [{ selector: '#buy' }, { selector: '#hero > h1' }] });
    await expect(page.locator('[data-ink]').last()).toHaveAttribute('d', /^M.+L/);
});

test('a drag across words points at the words, and a note can be on the whole page', async ({ page }) => {
    const { review, api } = await seedReview('Words and the page', { elements: true });
    await open(page, review.review_url);

    const [from, to] = [await at(page, 225, 124), await at(page, 330, 126)];
    await page.mouse.move(from.x, from.y);
    await page.mouse.down();
    await page.mouse.move(to.x, to.y, { steps: 5 });
    await expect(page.locator('[data-drawn-words]')).toHaveCount(1);
    await page.mouse.up();
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await expect(note.locator('[data-pending-words]')).toContainText('for every');
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Say who it is for.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    await page.getByRole('button', { name: 'Whole page', exact: true }).click();
    await expect(note.locator('[data-pending-words]')).toContainText('Whole page');
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Feels crowded.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await page.getByRole('button', { name: 'Open mark M2, on the whole page' }).click();
    await expect(page.getByRole('dialog', { name: 'Mark M2' })).toContainText('On the whole page');

    await expect.poll(async () => pins(api, review.id)).toMatchObject([
        { words: { quote: 'for every' }, element: { selector: '#hero > h1', via: 'words' } },
        { whole_page: true, area: null },
    ]);
});

test('the collector finds each word, a line at a time', async ({ page }) => {
    const script = await (await page.request.get('/capture/elements.js')).text();
    await page.setContent('<body style="margin:0"><p style="width:220px;font:20px/30px monospace">One two <a href="#">three four</a> five six seven</p><button>Buy now</button><p style="opacity:0">Unseen</p></body>');
    const map = await page.evaluate(script) as { elements: { kind: string }[]; lines: [number, number, number, number[], string][] };

    expect(map.lines.map((line) => line[4]).join(' ')).toBe('One two three four five six seven Buy now');
    const paragraph = map.elements.findIndex((element) => element.kind === 'Paragraph');
    const own = map.lines.filter((line) => line[0] === paragraph);
    expect(own.length).toBeGreaterThan(1);
    for (const [, , , spans, words] of own) expect(spans.length).toBe(2 * words.split(' ').length);
});

test('the collector names what broke, and leaves a healthy page alone', async ({ page }) => {
    const script = await (await page.request.get('/capture/elements.js')).text();
    const problemsOn = async (html: string) => {
        await page.setContent(html);
        await page.waitForTimeout(100);
        return (await page.evaluate(script) as { problems: { kind: string; element: number | null; names?: string[]; detail?: string; count?: number }[] }).problems;
    };

    expect(await problemsOn(`<body style="margin:0;color:#111">
        <h1>Plans</h1><p style="color:#595959">Dark enough to read</p>
        <div style="background:#111"><a href="/buy" style="color:#fff">Buy now</a></div>
        <div style="background-image:linear-gradient(#000,#333)"><p style="color:#fff">On a gradient</p></div>
        <div style="position:relative;height:80px"><div style="position:absolute;inset:0;background:#000"></div><p style="position:relative;color:#fff">On a layer behind</p></div>
        <button disabled style="color:#ccc">Not yet</button>
        <a href="#a">Top</a><a href="#b">More</a></body>`)).toEqual([]);

    const found = await problemsOn(`<body style="margin:0;color:#111">
        <img src="data:text/plain,x" alt=""><img src="/not-there.png" width="200" height="100" alt="Boots">
        <p style="color:#bbb">Faint words here</p><p style="color:#bbb">More faint words</p>
        <button>Add to bag</button><button>Add to cart</button>
        <div style="width:3000px;height:10px"><h2 style="width:2900px">Wide</h2></div></body>`);
    expect(found.map((problem) => problem.kind).sort()).toEqual(['contrast', 'image', 'names', 'sideways']);
    expect(found.find((problem) => problem.kind === 'contrast')).toMatchObject({ detail: 'Faint words here', count: 2 });
    expect(found.find((problem) => problem.kind === 'names')?.names).toEqual(['Add to bag', 'Add to cart']);
});

test('something the capture found becomes a mark, and can be undone', async ({ page }) => {
    const { review, api } = await seedReview('Found', { elements: true });
    await open(page, review.review_url);

    await page.getByRole('tab', { name: /Hints/ }).click();
    const list = page.locator('[data-problems]');
    await expect(list.getByText('Hard to read')).toBeVisible();
    await list.getByRole('button', { name: 'Mark it: Hard to read' }).click();
    await expect(list.getByText('Marked M1')).toBeVisible();
    expect((await pins(api, review.id))[0]).toMatchObject({ severity: 'must-fix', element: { selector: '#hero > h1' } });

    await page.getByRole('button', { name: 'Undo' }).click();
    await expect(list.getByRole('button', { name: 'Mark it: Hard to read' })).toBeVisible();
    expect(await pins(api, review.id)).toHaveLength(0);
});

test('a mark covers its part at every size, and All sizes shows them side by side', async ({ page }) => {
    const { review, api } = await seedReview('Sizes', { details: FIXTURE_SIZES, shots: 2 });
    await open(page, review.review_url);
    const note = page.getByRole('dialog', { name: 'Leave a note' });

    // On the widest size a note covers them all; the button is on no other size.
    let spot = await at(page, 150, 230);
    await page.mouse.click(spot.x, spot.y);
    await note.getByRole('button', { name: 'More options' }).click();
    await expect(note.locator('[data-element-chip]')).toBeVisible();
    await expect(note.locator('[data-pending-sizes]')).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(note).toBeHidden();

    spot = await at(page, 300, 120);
    await page.mouse.click(spot.x, spot.y);
    await expect(note.locator('[data-pending-sizes]')).toContainText('On 1200px and 400px');
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Shorter.');
    await note.getByRole('textbox', { name: 'Mark note' }).press('Enter');
    await expect(note).toBeHidden();
    expect((await pins(api, review.id))[0]).toMatchObject({ sizes: ['1200px', '400px'], also_at: [{ size: '400px', area: { x: 0.05 } }] });

    await page.getByRole('button', { name: 'All sizes' }).click();
    const sizes = page.locator('[data-all-sizes]');
    await expect(sizes.getByText('1 mark')).toHaveCount(2);
    await expect(sizes.getByText('Not opened yet').locator('visible=true')).toHaveCount(1);
    await sizes.getByRole('button', { name: 'Open 400px' }).click();
    await expect(sizes).toBeHidden();
    const covering = page.locator('[data-covering-mark]:visible');
    await expect(covering).toBeVisible();

    // Back to the mark, and keep it to the size it was made on.
    await covering.getByRole('button').click();
    const detail = page.getByRole('dialog', { name: 'Mark M1' });
    await detail.getByRole('button', { name: 'Only 1200px' }).click();
    await expect(detail.locator('[data-mark-sizes]')).toContainText('Only on 1200px');
    expect((await pins(api, review.id))[0].sizes).toEqual(['1200px']);
});

test('a note can come with an example, and a question from the agent is answered with a tap', async ({ page }) => {
    const { review, api } = await seedReview('Show and answer', { elements: true });
    await open(page, review.review_url);

    const spot = await at(page, 300, 120);
    await page.mouse.click(spot.x, spot.y);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await note.getByLabel('Pick a picture').setInputFiles('tests/e2e/fixtures/shot.png');
    await expect(note.getByRole('img', { name: 'Your example' })).toBeVisible();
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Closer to this.');
    await note.getByRole('textbox', { name: 'Mark note' }).press('Enter');
    await expect(note).toBeHidden();
    await expect.poll(async () => (await pins(api, review.id))[0]?.example_url).toContain('/shots/');

    const [mark] = await pins(api, review.id);
    await mcp(api, 'tools/call', { name: 'reply_to_marks', arguments: { id: review.id, replies: [{ id: mark.id, body: 'Which size?', options: ['The big one', 'The small one'] }] } });
    await page.reload();
    await expect(page.getByText('Needs your answer')).toBeVisible();
    await page.getByRole('button', { name: 'Open mark M1' }).click();
    const detail = page.getByRole('dialog', { name: 'Mark M1' });
    await expect(detail.getByRole('img', { name: 'The example added to this mark' })).toBeVisible();
    await detail.getByRole('button', { name: 'The small one' }).click();
    await expect(detail.getByRole('button', { name: 'The big one' })).toHaveCount(0);
    await expect.poll(async () => (await pins(api, review.id))[0].awaiting_reply).toBe(true);
});
