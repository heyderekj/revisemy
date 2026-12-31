import { expect, Page, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { FIXTURE_SIZES, mcp, ROOT, seedReview } from './support/app';

type HostMessage = { copy: 'older' | 'newer'; method: string; params: any };

/**
 * The inline review as an MCP Apps host shows it: the real ui:// resource,
 * twice in one chat (two get_review calls), inside a fake host page
 * (fixtures/mcp-host.html) that answers the app and logs what it sends.
 * Both are served by Playwright, on the app's origin, so the copies share
 * a BroadcastChannel and tools/call reaches the real MCP server.
 */
async function openInHost(page: Page, title: string, { silentMessage = false, ...seed }: { silentMessage?: boolean } & Parameters<typeof seedReview>[1] = {}) {
    const { api, token, review } = await seedReview(title, seed);

    // A mark, so asking for changes has something to send.
    const shot = (await (await api.get(`/api/reviews/${review.id}`)).json()).screenshots[0];
    const marked = await mcp(api, 'tools/call', {
        name: 'add_mark',
        arguments: { review_id: review.id, screenshot_id: shot.id, x: 0.5, y: 0.5, severity: 'must-fix', body: 'Button label is vague.' },
    });
    expect(marked.isError, JSON.stringify(marked.content)).toBeFalsy();

    const resource = await mcp(api, 'resources/read', { uri: 'ui://revisemy/review-app' });
    const app = resource.contents[0].text as string;

    // Two calls, two snapshots: the second copy is the newer one.
    const older = await mcp(api, 'tools/call', { name: 'get_review', arguments: { id: review.id } });
    const newer = await mcp(api, 'tools/call', { name: 'get_review', arguments: { id: review.id } });
    expect(newer.structuredContent.snapshot_at > older.structuredContent.snapshot_at).toBeTruthy();

    const config = { token, silentMessage, results: { older, newer } };
    const host = readFileSync(resolve(ROOT, 'tests/e2e/fixtures/mcp-host.html'), 'utf8').replace('/*CONFIG*/null', JSON.stringify(config));

    await page.route('**/__e2e/host', (route) => route.fulfill({ contentType: 'text/html', body: host }));
    await page.route('**/__e2e/review-app', (route) =>
        route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head><meta charset="utf-8"></head><body>${app}</body></html>` }),
    );
    await page.goto('/__e2e/host');

    const log = () => page.evaluate(() => (window as any).hostLog as HostMessage[]);
    const sent = async (copy: HostMessage['copy'], method: string) => (await log()).filter((m) => m.copy === copy && m.method === method);

    return { api, review, sent, older: page.frameLocator('#older'), newer: page.frameLocator('#newer') };
}

test('the inline review hands the decision back to the chat', async ({ page }) => {
    const { api, review, sent, older, newer } = await openInHost(page, 'Inline handoff');

    // One live copy: the older one folds away and points down the chat.
    await expect(older.getByText('continues further down the chat')).toBeVisible();
    await expect(newer.getByRole('button', { name: 'Send to your agent' })).toBeVisible();
    await expect(newer.getByText('continues further down the chat')).toHaveCount(0);

    // What the agent should know arrives without starting a turn.
    await expect.poll(async () => (await sent('newer', 'ui/update-model-context')).length).toBeGreaterThan(0);
    const context = (await sent('newer', 'ui/update-model-context')).at(-1)!;
    expect(context.params.structuredContent.review_id).toBe(review.id);
    expect(context.params.content[0].text).toContain('1 open mark');

    // A decision waits with Undo, as on the web; Undo takes it back.
    await newer.getByRole('button', { name: 'Send to your agent' }).click();
    await expect(newer.getByText(/Sending changes in \d+s/)).toBeVisible();
    await newer.getByRole('button', { name: 'Undo' }).click();
    await expect(newer.getByRole('button', { name: 'Send to your agent' })).toBeVisible();
    expect((await (await api.get(`/api/reviews/${review.id}`)).json()).status).toBe('pending');

    // Deciding says so in the chat, once, as the person.
    await newer.getByRole('button', { name: 'Send to your agent' }).click();
    await newer.getByRole('button', { name: 'Send now' }).click();
    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).status).toBe('changes_requested');
    await expect.poll(async () => (await sent('newer', 'ui/message')).length).toBe(1);
    const [message] = await sent('newer', 'ui/message');
    expect(message.params.role).toBe('user');
    expect(message.params.content[0].text).toMatch(/^I asked for changes on Inline handoff, pass 1: 1 mark to fix\./);
    await page.waitForTimeout(1_000);
    expect(await sent('newer', 'ui/message')).toHaveLength(1);
    expect(await sent('older', 'ui/message')).toHaveLength(0);
    await expect(newer.getByText('Tell your agent in the chat to carry on.')).toHaveCount(0);

    // Full screen asks the host for it.
    await newer.getByRole('button', { name: 'Full screen' }).click();
    await expect.poll(async () => (await sent('newer', 'ui/request-display-mode')).map((m) => m.params.mode)).toEqual(['fullscreen']);
    await expect(newer.getByRole('button', { name: 'Back to the chat' })).toBeVisible();
});

test('opening a mark inline shows what the web shows', async ({ page }) => {
    const { newer } = await openInHost(page, 'Inline detail');

    await newer.locator('button', { hasText: /^M1$/ }).first().click();
    const detail = newer.locator('[data-mark-detail]:visible');
    await expect(detail.getByText('Button label is vague.')).toBeVisible();
});

test('a host that never takes the message leaves the person a nudge', async ({ page }) => {
    test.slow();
    const { sent, newer } = await openInHost(page, 'Silent host', { silentMessage: true });

    await newer.getByRole('button', { name: 'Send to your agent' }).click();
    await newer.getByRole('button', { name: 'Send now' }).click();
    await expect.poll(async () => (await sent('newer', 'ui/message')).length).toBe(1);
    // The app gives the host eight seconds to answer.
    await expect(newer.getByText('Tell your agent in the chat to carry on.')).toBeVisible({ timeout: 12_000 });
});

test('the inline review marks the element under a click, as the web does', async ({ page }) => {
    const { api, review, sent, newer } = await openInHost(page, 'Inline elements', { elements: true });

    // The frame asks for the shot's elements, then Snap shows.
    await expect(newer.getByRole('button', { name: 'Snap' })).toBeVisible();
    expect((await sent('newer', 'tools/call')).some((m) => m.params.name === 'get_shot_elements')).toBeTruthy();

    // Hover the fixture's #buy button (100,200 200×60 on a 1200×800 shot).
    const shot = newer.locator('[x-ref="overlay"]');
    await shot.scrollIntoViewIfNeeded();
    const box = (await shot.boundingBox())!;
    const x = box.x + (200 / 1200) * box.width;
    const y = box.y + (230 / 800) * box.height;
    await page.mouse.move(x, y);
    await expect(newer.locator('[data-element-hover]')).toContainText('Button · Buy now · 200 × 60');

    // Click: the composer names it and shows what the page says about it.
    await page.mouse.click(x, y);
    await newer.getByRole('button', { name: 'More options' }).click();
    const pending = newer.locator('[data-pending-element]');
    await expect(pending.locator('[data-element-chip]')).toContainText('Button');
    const inspect = newer.locator('[data-element-inspect]:visible');
    await inspect.getByText('Inspect').click();
    await expect(inspect).toContainText('#2563eb');
    await inspect.getByRole('button', { name: /Reference Background #2563eb/ }).click();
    await inspect.getByText('More properties', { exact: true }).click();
    await inspect.getByRole('button', { name: 'Reference Line height 24px' }).click();
    await expect(newer.getByRole('button', { name: /Remove reference to Background/ })).toBeVisible();

    await newer.getByRole('textbox', { name: 'Mark note' }).fill('Optional: make the button more specific.');
    await expect(newer.getByRole('radio', { name: 'Nice to have', includeHidden: true })).toBeChecked();
    await newer.getByRole('textbox', { name: 'Mark note' }).fill('Make the button say what you get.');
    await newer.getByRole('button', { name: 'Save mark' }).click();

    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins
        .find((p: any) => p.body === 'Make the button say what you get.')).toMatchObject({
        element: { selector: '#buy' },
        element_references: [{ selector: '#buy', property: { label: 'Background', value: '#2563eb' } }, { selector: '#buy', property: { label: 'Line height', value: '24px' } }],
    });
    await expect(newer.locator('[data-element-chip]:visible', { hasText: 'Buy now' }).first()).toBeVisible();
    await newer.locator('button', { hasText: /^M2$/ }).first().click();
    const detail = newer.locator('[data-mark-detail]:visible');
    await detail.locator('[data-element-inspect] > summary').click();
    await expect(detail.getByRole('button', { name: /Reference Background #2563eb/ })).toBeVisible();
});

test('inline Share checks the latest guest link and works without clipboard access', async ({ page, context }) => {
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'clipboard', { configurable: true, value: undefined });
    });
    const { newer, review, sent } = await openInHost(page, 'Share from chat');

    const share = newer.getByRole('button', { name: 'Share', exact: true });
    await share.click();
    const guestLink = newer.getByRole('textbox', { name: 'Guest link' });
    await expect(guestLink).toBeVisible();
    const previous = await guestLink.inputValue();
    expect(previous).not.toBe(review.review_url);

    await newer.getByRole('button', { name: 'Copy link' }).click();
    await expect(newer.getByText('Copy the selected link to share it.')).toBeVisible();
    await expect(guestLink).toBeFocused();
    expect((await page.request.get(previous)).ok()).toBeTruthy();

    await newer.getByRole('button', { name: 'Manage sharing on the web' }).click();
    await expect.poll(async () => (await sent('newer', 'ui/open-link')).at(-1)?.params.url).toBe(review.review_url + '?share=1');
    await share.click();

    const web = await context.newPage();
    try {
        await web.goto(review.review_url + '?share=1');
        await expect(web.getByRole('button', { name: 'Copy link' })).toBeVisible();
        web.once('dialog', (dialog) => dialog.accept());
        await web.getByRole('button', { name: 'New link' }).click();
        await expect(web.getByText('New guest link ready')).toBeVisible();
    } finally {
        await web.close();
    }

    await share.click();
    await expect(guestLink).not.toHaveValue(previous);
    expect((await page.request.get(await guestLink.inputValue())).ok()).toBeTruthy();
    expect((await page.request.get(previous)).status()).toBe(404);
});

test('an inline reaction also appears on the web review', async ({ page, context }) => {
    const { newer, review } = await openInHost(page, 'React from chat');
    await newer.getByRole('button', { name: 'M1', exact: true }).first().click();
    const detail = newer.locator('[data-mark-detail]:visible');
    await detail.getByRole('textbox', { name: 'Reply on this mark' }).fill('Try the shorter label.');
    await detail.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(detail.getByText('Try the shorter label.')).toBeVisible();

    await detail.getByRole('button', { name: 'Add reaction' }).click();
    await detail.getByRole('button', { name: 'Like', exact: true }).click();
    await expect(detail.getByRole('button', { name: 'Like (1)' })).toHaveAttribute('aria-pressed', 'true');

    const web = await context.newPage();
    try {
        await web.goto(review.review_url);
        await web.locator('[data-mark-id]').first().click();
        const reaction = web.getByRole('dialog', { name: 'Mark M1' }).getByRole('button', { name: 'Like (1)' });
        await expect(reaction).toHaveAttribute('aria-pressed', 'true');
    } finally {
        await web.close();
    }

    await detail.getByRole('button', { name: 'Like (1)' }).click();
    await expect(detail.getByRole('button', { name: 'Like (1)' })).toHaveCount(0);
});


test('the inline board reviews a fix with before and after evidence', async ({ page }) => {
    const { newer, api, review } = await openInHost(page, 'Inline fix review');
    const snapshot = (await (await api.get(`/api/reviews/${review.id}`)).json());
    const mark = snapshot.work_packets.pins[0];
    await mcp(api, 'tools/call', {
        name: 'decide_review',
        arguments: { review_id: review.id, decision: 'changes_requested' },
    });
    const after = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACklEQVR4nGMAAQAABQABDQottAAAAABJRU5ErkJggg==';
    const result = await api.post(`/api/reviews/${review.id}/marks/resolve`, {
        data: { marks: [{ id: mark.id, status: 'resolved', after_image: after }] },
    });
    expect(result.ok(), await result.text()).toBeTruthy();

    await newer.getByRole('button', { name: 'Refresh' }).click();
    await newer.getByRole('button', { name: 'Board · 1' }).click();
    await newer.getByRole('button', { name: 'Review 1 fix' }).click();
    const detail = newer.locator('[data-mark-detail]:visible');
    await detail.getByRole('button', { name: 'Side by side' }).click();
    await expect(detail.getByRole('img', { name: 'Before — marked area' })).toBeVisible();
    await expect(detail.getByRole('img', { name: 'After — submitted screenshot of the fix' })).toBeVisible();
    await detail.getByRole('button', { name: 'Verify & next' }).click();
    await expect(newer.getByText('All ready fixes reviewed.')).toBeVisible();
});

test('the inline review moves a part by pointing at where it goes', async ({ page }) => {
    const { api, review, newer } = await openInHost(page, 'Inline move', { elements: true });
    await expect(newer.getByRole('button', { name: 'Snap' })).toBeVisible();

    const shot = newer.locator('[x-ref="overlay"]');
    await shot.scrollIntoViewIfNeeded();
    const at = async (x: number, y: number) => {
        const box = (await shot.boundingBox())!;
        return [box.x + (x / 1200) * box.width, box.y + (y / 800) * box.height] as const;
    };
    await page.mouse.click(...(await at(200, 230)));
    await newer.locator('[data-ask-button]').click();
    await newer.locator('[data-mark-asks]').getByRole('button', { name: 'Move', exact: true }).click();
    await shot.scrollIntoViewIfNeeded();
    await page.mouse.move(...(await at(300, 110)));
    await expect(newer.locator('[data-drop-line]')).toContainText('Above Heading “Plans for every team”');
    await page.mouse.click(...(await at(300, 110)));
    await expect(newer.locator('[data-pending-move]')).toContainText('Move it above Heading “Plans for every team”');
    await newer.getByRole('button', { name: 'Save mark' }).click();

    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins
        .find((p: any) => p.ask)).toMatchObject({
        body: 'Move this above Heading “Plans for every team”.',
        ask: { do: 'move', place: 'above', to: { selector: '#hero > h1' } },
    });
});

test('the inline review points at several parts, matches one to another and keeps a drawing', async ({ page }) => {
    const { api, review, newer } = await openInHost(page, 'Inline tools', { elements: true });
    const pins = async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins;
    const shot = newer.locator('[x-ref="overlay"]');
    const at = async (x: number, y: number) => {
        await shot.scrollIntoViewIfNeeded();
        const box = (await shot.boundingBox())!;
        return [box.x + (x / 1200) * box.width, box.y + (y / 800) * box.height] as const;
    };
    const tool = async (name: string) => {
        await newer.locator('[data-tool-slot]').click();
        await newer.locator(`[data-tool=${name}]`).click();
    };
    const save = async (body: string) => {
        await newer.getByRole('button', { name: 'Save mark' }).click();
        await expect.poll(async () => (await pins()).map((pin: any) => pin.body)).toContain(body);
    };

    await tool('several');
    await page.mouse.click(...(await at(200, 230)));
    await page.mouse.click(...(await at(300, 120)));
    await newer.getByRole('button', { name: 'Write a note' }).click();
    await newer.locator('[data-ask-button]').click();
    await newer.getByRole('button', { name: 'Line up' }).click();
    await save('Line these up.');

    await tool('match');
    await page.mouse.click(...(await at(200, 230)));
    await page.mouse.click(...(await at(300, 120)));
    await expect(newer.locator('[data-pending-move]')).toContainText('Make it look like Heading “Plans for every team”');
    await save('Make this look like Heading “Plans for every team”.');

    await tool('draw');
    await page.mouse.move(...(await at(150, 230)));
    await page.mouse.down();
    await page.mouse.move(...(await at(300, 280)));
    await page.mouse.move(...(await at(420, 124)));
    await page.mouse.up();
    await newer.getByRole('button', { name: 'Write a note' }).click();
    await newer.getByRole('textbox', { name: 'Mark note' }).fill('Swap these.');
    await save('Swap these.');

    expect((await pins()).map((pin: any) => [pin.ask?.do, pin.parts?.length, pin.drawn])).toEqual(
        expect.arrayContaining([['align', 2, undefined], ['match', undefined, undefined], [undefined, 2, true]]),
    );
});

test('the inline review points at words, and at the whole page', async ({ page }) => {
    const { api, review, newer } = await openInHost(page, 'Inline words', { elements: true });
    const pins = async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins;
    const note = newer.getByRole('textbox', { name: 'Mark note' });
    const at = async (x: number, y: number) => {
        await newer.locator('[x-ref="overlay"]').scrollIntoViewIfNeeded();
        const box = (await newer.locator('[x-ref="overlay"]').boundingBox())!;
        return [box.x + (x / 1200) * box.width, box.y + (y / 800) * box.height] as const;
    };

    await page.mouse.move(...(await at(225, 124)));
    await page.mouse.down();
    await page.mouse.move(...(await at(330, 126)), { steps: 4 });
    await page.mouse.up();
    await expect(newer.locator('[data-pending-words]')).toContainText('for every');
    await note.fill('Say who it is for.');
    await newer.getByRole('button', { name: 'Save mark' }).click();
    await expect.poll(async () => (await pins()).map((pin: any) => pin.words?.quote)).toContain('for every');

    await newer.locator('[data-tool=page]').click();
    await expect(newer.locator('[data-pending-words]')).toContainText('Whole page');
    // No words needed.
    await newer.getByRole('button', { name: 'Save mark' }).click();
    await expect.poll(async () => (await pins()).find((pin: any) => pin.whole_page)?.body).toBe('This needs work.');
});

test('the inline review sends an example, and answers the agent with a tap', async ({ page }) => {
    const { api, review, newer } = await openInHost(page, 'Inline example', { elements: true });
    const pins = async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins;

    await newer.locator('[data-tool=page]').click();
    await newer.getByLabel('Pick a picture').setInputFiles(resolve(ROOT, 'tests/e2e/fixtures/shot.png'));
    await expect(newer.getByRole('img', { name: 'Your example' })).toBeVisible();
    await newer.getByRole('textbox', { name: 'Mark note' }).fill('Closer to this.');
    await newer.getByRole('button', { name: 'Save mark' }).click();
    await expect.poll(async () => (await pins()).some((pin: any) => pin.example_url)).toBe(true);

    const mark = (await pins()).find((pin: any) => ! pin.example_url);
    await mcp(api, 'tools/call', { name: 'reply_to_marks', arguments: { id: review.id, replies: [{ id: mark.id, body: 'Which one?', options: ['Buy now', 'Get started'] }] } });
    await expect(newer.getByText('Needs your answer').first()).toBeVisible({ timeout: 15000 });
    await newer.getByRole('button', { name: 'M1', exact: true }).click();
    await newer.getByRole('button', { name: 'Get started' }).first().click();
    await expect.poll(async () => (await pins()).find((pin: any) => pin.id === mark.id).awaiting_reply).toBe(true);
});

test('the inline review marks what the capture found', async ({ page }) => {
    const { api, review, newer } = await openInHost(page, 'Inline found', { elements: true });

    const list = newer.locator('[data-problems]');
    await list.getByRole('button', { name: 'Mark it: A script stopped' }).click();
    await expect(list.getByText('Marked M2')).toBeVisible();
    const pins = (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins;
    expect(pins.find((pin: any) => pin.whole_page)?.body).toContain('cart is not defined');
});

test('the inline review keeps a mark to one size, or covers them all', async ({ page }) => {
    const { api, review, newer } = await openInHost(page, 'Inline sizes', { details: FIXTURE_SIZES, shots: 2 });
    const pins = async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins;

    await expect(newer.getByRole('button', { name: 'Snap' })).toBeVisible();
    const shot = newer.locator('[x-ref="overlay"]');
    await shot.scrollIntoViewIfNeeded();
    const box = (await shot.boundingBox())!;
    await page.mouse.click(box.x + 0.25 * box.width, box.y + 0.15 * box.height);
    const sizes = newer.locator('[data-pending-sizes]');
    await newer.getByRole('button', { name: 'More options' }).click();
    await sizes.getByRole('button', { name: 'Only 1200px' }).click();
    await expect(sizes).toContainText('Only on 1200px');
    await sizes.getByRole('button', { name: 'Every size' }).click();
    await newer.getByRole('textbox', { name: 'Mark note' }).fill('Shorter.');
    await newer.getByRole('button', { name: 'Save mark' }).click();
    await expect.poll(async () => (await pins()).find((pin: any) => pin.body === 'Shorter.')?.sizes).toEqual(['1200px', '400px']);
    await expect(newer.locator('[data-covering-mark]')).toHaveCount(0);
});
