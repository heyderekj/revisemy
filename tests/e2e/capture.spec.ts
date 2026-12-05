import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { path, ROOT, seedReview } from './support/app';

test('website capture shows each size land and can open a partial review', async ({ page }) => {
    const { review } = await seedReview();

    await page.addInitScript(() => {
        const fetch = window.fetch;
        window.fetch = (input, init) => {
            if (init?.method !== 'POST' || new URL(String(input), location.href).pathname !== '/new') {
                return fetch(input, init);
            }

            const stream = new ReadableStream({
                start(controller) {
                    window.addEventListener('capture-step', (event) => {
                        const frame = (event as CustomEvent).detail;
                        controller.enqueue(new TextEncoder().encode('data: ' + JSON.stringify(frame) + '\n\n'));
                        if (frame.done) controller.close();
                    });
                },
            });
            return Promise.resolve(new Response(stream, { headers: { 'Content-Type': 'text/event-stream' } }));
        };
    });

    await page.goto('/new');
    await page.getByLabel('Page address').fill('example.com/pricing');
    await page.getByRole('button', { name: 'Start the review' }).click();
    const dialog = page.getByRole('dialog', { name: 'Capturing the page' });
    const status = dialog.getByRole('status');
    const size = (name: string) => dialog.getByRole('listitem').filter({ hasText: name });
    const send = (frame: { step: string } | { done: string }) => page.evaluate((detail) => {
        window.dispatchEvent(new CustomEvent('capture-step', { detail }));
    }, frame);

    await expect(status).toContainText('Opening the page');
    await expect(size('Tablet')).toContainText('Waiting');
    await send({ step: 'shoot' });
    await send({ step: 'shot:mobile-375' });
    await send({ step: 'shot:desktop-1280' });
    await expect(status).toContainText('Finishing the tablet view');
    await expect(status).toContainText('2 of 3 sizes captured');
    await expect(size('Tablet')).toContainText('Capturing');
    await expect(size('Phone')).toContainText('Captured');

    await send({ step: 'failed:shot:tablet-768' });
    await send({ step: 'save' });
    await expect(status).toContainText('Saving your review');
    await expect(size('Tablet')).toContainText('Unavailable');
    await send({ done: path(review.review_url) });
    await expect(page).toHaveURL(path(review.review_url));
});

test('matching named screenshots can be compared across passes', async ({ page }) => {
    const { api } = await seedReview();
    const image = 'data:image/png;base64,' + readFileSync(resolve(ROOT, 'tests/e2e/fixtures/shot.png')).toString('base64');
    const previous = await api.post('/api/reviews', {
        data: {
            title: 'Previous pass',
            images: [image, image],
            image_details: [{ state: 'Menu closed' }, { state: 'Menu open' }],
        },
    });
    expect(previous.status()).toBe(201);
    const first = await previous.json();
    const response = await api.post('/api/reviews', {
        data: {
            title: 'Current pass',
            parent_id: first.id,
            images: [image, image],
            image_details: [{ state: 'Menu open' }, { state: 'Form errors' }],
        },
    });
    expect(response.status()).toBe(201);
    const current = await response.json();
    expect(current.screenshots[0].comparison.url).toBe(first.screenshots[1].url);
    expect(current.screenshots[1].comparison).toBeNull();

    await page.goto(path(current.review_url));
    await expect(page.getByRole('button', { name: 'Screenshot: Menu open' })).toBeVisible();
    await page.getByRole('button', { name: 'Compare with previous pass' }).click();
    await expect(page.getByRole('img', { name: 'Previous pass screenshot' })).toBeVisible();
    await expect(page.getByRole('img', { name: 'This pass screenshot' })).toBeVisible();
    await expect(page.getByRole('img', { name: 'Screenshot 1' })).toBeHidden();
    await page.getByRole('button', { name: 'Back to screenshot' }).click();
    await expect(page.getByRole('img', { name: 'Screenshot 1' })).toBeVisible();
});
