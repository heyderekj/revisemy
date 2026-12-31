import { expect, Page, test } from '@playwright/test';
import { createServer, Server } from 'node:http';
import { AddressInfo } from 'node:net';
import { APP } from './support/app';

/**
 * The feedback widget on somebody else's site: a scrolled page with a header
 * stuck to the top, served from another address than the app's.
 */
let server: Server;
let site = '';
let html = '';

test.beforeAll(async () => {
    server = createServer((_, response) => response.setHeader('Content-Type', 'text/html').end(html));
    await new Promise<void>((ready) => server.listen(0, '127.0.0.1', ready));
    site = `http://localhost:${(server.address() as AddressInfo).port}/pricing`;
});
test.afterAll(() => server.close());

async function newKey(page: Page): Promise<string> {
    await page.goto('/widget');
    await page.getByLabel('Your site’s address').fill('shop.test');
    await page.getByRole('button', { name: 'Get the code' }).click();
    const code = await page.locator('pre').first().textContent();

    return code!.match(/data-key="(w_\w+)"/)![1];
}

async function openSite(page: Page, key: string, attributes = '') {
    html = `<!doctype html><meta name="viewport" content="width=device-width"><title>Shop</title>
        <style>html{font-size:10px}body{margin:0;font:18px sans-serif;background:#fff}header{position:sticky;top:0;background:#123;color:#fff;padding:20px}
        section{height:700px;padding:40px}#plans{background:#e8f0ff}h2{width:max-content}#buy{display:inline-block;padding:20px 40px;background:#2563eb;color:#fff}svg,button{display:none}</style>
        <header>Shop header</header><section><h1>Welcome</h1></section>
        <section id="plans" wire:key="plans" @click="open = true"><h2>Plans for every team</h2><a id="buy" href="#">Buy now</a></section><section>More</section>
        <script src="${APP}/widget.js" data-key="${key}" ${attributes} async></script>`;
    await page.goto(site);
}

async function circle(page: Page, selector: string) {
    const box = (await page.locator(selector).boundingBox())!;
    const [x, y, w, h] = [box.x - 6, box.y - 6, box.width + 12, box.height + 12];
    await page.mouse.move(x, y);
    await page.mouse.down();
    for (const [toX, toY] of [[x + w, y], [x + w, y + h], [x, y + h], [x, y + 4]]) {
        await page.mouse.move(toX, toY, { steps: 6 });
    }
    await page.mouse.up();
}

test('someone circles part of a site and it lands in the reviews', async ({ page }) => {
    await openSite(page, await newKey(page));
    await page.evaluate(() => window.scrollTo(0, 700));
    await page.getByRole('button', { name: 'Feedback' }).click();

    // The page still scrolls until there's a pen in hand.
    await page.mouse.move(300, 300);
    await page.mouse.wheel(0, 40);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(740);
    await expect(page.getByRole('button', { name: 'Send' })).toBeDisabled();
    await page.getByRole('button', { name: 'Like', exact: true }).click();
    await circle(page, '#plans h2');
    await page.getByRole('button', { name: 'Don’t like' }).click();
    await circle(page, '#buy');

    // The page holds still under the drawing.
    await page.mouse.wheel(0, 400);
    expect(await page.evaluate(() => window.scrollY)).toBe(740);

    await page.getByLabel('Your note').fill('The button gets lost here.');
    await page.getByLabel('Name (optional)').fill('Alex');
    await page.getByRole('button', { name: 'Send' }).click();
    await expect(page.getByText('Your feedback was sent.')).toBeVisible();

    await page.goto('/reviews');
    await expect(page.getByText('2 suggestions to look at')).toBeVisible();
    await page.getByRole('link', { name: /Feedback on localhost/ }).first().click();
    await expect(page.getByText('The button gets lost here.').first()).toBeVisible();
    await expect(page.getByText('Alex · Like')).toBeVisible();
    await expect(page.locator('[data-ink].stroke-done')).toHaveCount(1);
    await expect(page.locator('[data-ink].stroke-problem')).toHaveCount(1);

    // Kept, it's a mark like any other, on the button they circled.
    const suggestion = page.locator('li[id^=fb-finding]', { hasText: 'Alex · Don’t like' });
    await suggestion.getByRole('button', { name: 'Accept as a mark' }).click();
    await page.getByRole('button', { name: 'As Must fix' }).click();
    await page.getByRole('tab', { name: /My marks/ }).click();
    await page.locator('li[id^=fb-mark]', { hasText: 'The button gets lost here.' }).click();
    await page.locator('[data-mark-details] summary:visible').click();
    await expect(page.getByText('Buy now').first()).toBeVisible();
});

test('it can wait for a link, and says so when it has been removed', async ({ page }) => {
    const key = await newKey(page);
    await openSite(page, key, 'data-show="link"');
    await page.waitForFunction(() => document.readyState === 'complete');
    await expect(page.getByRole('button', { name: 'Feedback' })).toHaveCount(0);
    await page.goto(site + '?feedback');
    await expect(page.getByRole('button', { name: 'Feedback' })).toBeVisible();

    const owner = await page.context().newPage();
    owner.on('dialog', (dialog) => dialog.accept());
    await owner.goto('/widget');
    await owner.getByRole('button', { name: 'Remove' }).click();
    await expect(owner.getByRole('button', { name: 'Remove' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Feedback' }).click();
    await page.getByRole('button', { name: 'Like', exact: true }).click();
    await page.getByRole('button', { name: 'Send' }).click();
    await expect(page.getByText('Feedback is turned off on this site.')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('button', { name: 'Feedback' })).toBeFocused();
});

test('it fits a phone @phone', async ({ page }) => {
    await openSite(page, 'demo');
    await page.getByRole('button', { name: 'Feedback' }).tap();
    await page.getByRole('button', { name: 'Like', exact: true }).tap();
    const card = (await page.getByRole('dialog', { name: 'Feedback' }).boundingBox())!;
    expect(card.x).toBeGreaterThanOrEqual(0);
    expect(card.x + card.width).toBeLessThanOrEqual(page.viewportSize()!.width);
    await page.getByRole('button', { name: 'Send' }).tap();
    await expect(page.getByText('This one wasn’t sent.')).toBeVisible();
});
