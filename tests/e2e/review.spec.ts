import { expect, Page, test } from '@playwright/test';
import { path, seedReview } from './support/app';

/** Drag a box over the screenshot, the way a person outlines what's off. */
async function outline(page: Page) {
    const shot = page.getByRole('img', { name: 'Screenshot 1' });
    await expect(shot).toBeVisible();
    const box = (await shot.boundingBox())!;
    await page.mouse.move(box.x + box.width * 0.1, box.y + box.height * 0.2);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width * 0.4, box.y + box.height * 0.5, { steps: 8 });
    await page.mouse.up();
}

test('a person marks a region and sends it back for changes', async ({ page }) => {
    const { review, api } = await seedReview();
    page.on('dialog', (dialog) => dialog.accept());

    await page.goto(path(review.review_url));
    await outline(page);

    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await expect(note).toBeVisible();
    const markType = note.getByRole('radiogroup', { name: 'Kind of mark' });
    const kind = note.getByRole('button', { name: /^Kind of mark/ });
    const body = note.getByRole('textbox', { name: 'Mark note' });
    // Praise is a keep, a polite request is still a fix, and only a real question waits for an answer.
    for (const [words, type] of [
        ['These sections are great!', 'Keep this'],
        ['Love this! But move it further down.', 'Must fix'],
        ['Too faint to read. Can we make it darker?', 'Must fix'],
        ['Can you explain what this does?', 'Question'],
        ['Is this the right photo?', 'Question'],
    ]) {
        await body.fill(words);
        await expect(kind).toHaveAccessibleName('Kind of mark: ' + type);
    }
    // The button opens the four by name.
    await expect(markType).toBeHidden();
    await kind.click();
    await markType.getByText('Must fix', { exact: true }).click();
    await expect(markType).toBeHidden();
    await expect(kind).toHaveAccessibleName('Kind of mark: Must fix');
    await expect(body).toBeFocused();
    await body.fill('Should this crowd the headline?');
    await expect(kind).toHaveAccessibleName('Kind of mark: Must fix');
    await body.fill('The headline crowds the nav.');

    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    await expect(page.getByText('The headline crowds the nav.').first()).toBeVisible();
    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins[0]?.body).toBe('The headline crowds the nav.');


    await page.locator('[data-drawer-handoff]').getByRole('button', { name: 'Add a note for your agent' }).click();
    await page.getByRole('textbox', { name: 'Decision note' }).fill('Keep the navigation visible.');
    await page.getByRole('button', { name: 'Done', exact: true }).click();

    await page.locator('[data-drawer-handoff]').getByRole('button', { name: 'Send to agent' }).click();
    await expect(page.getByText(/Sending changes to the agent in \d+s/)).toBeVisible();
    await page.getByRole('button', { name: 'Send now' }).click();
    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).status).toBe('changes_requested');
    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).decision_note).toBe('Keep the navigation visible.');
});

test('a mark saves with nothing written', async ({ page }) => {
    const { review, api } = await seedReview('No words');
    await page.goto(path(review.review_url));
    await outline(page);

    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await note.getByRole('button', { name: /^Kind of mark/ }).click();
    await note.getByRole('radiogroup').getByText('Nice to have').click();
    // An ask shows on its button, and a second press takes it back.
    const ask = note.locator('[data-ask-button]');
    await ask.click();
    await note.locator('[data-mark-asks]').getByRole('button', { name: 'Remove', exact: true }).click();
    await expect(ask).toHaveText('Remove');
    await ask.click();
    await note.locator('[data-mark-asks]').getByRole('button', { name: 'Remove', exact: true }).click();
    await expect(ask).toHaveText('Ask for…');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();
    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).work_packets.pins[0])
        .toMatchObject({ body: 'This could be better.', severity: 'nit' });
});

test('a person approves a pass with nothing marked', async ({ page }) => {
    const { review, api } = await seedReview('Empty pass');
    await page.goto(path(review.review_url));
    await page.getByRole('button', { name: 'Approve' }).first().click();
    // A decision waits a few seconds so it can be taken back; let it run out.
    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).status, { timeout: 15_000 }).toBe('approved');
});

test('a removed mark comes back with Undo, and a decision can be called off', async ({ page }) => {
    const { review, api } = await seedReview('Second thoughts');

    await page.goto(path(review.review_url));
    await outline(page);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Tighten the gap under the hero.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    await page.locator('[data-opens-mark]').first().click();
    await page.getByRole('dialog', { name: 'Mark M1' }).getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('Removed M1')).toBeVisible();
    await expect(page.getByText('Tighten the gap under the hero.')).toHaveCount(0);
    await page.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByText('Tighten the gap under the hero.').first()).toBeVisible();

    await page.getByRole('button', { name: 'Approve' }).first().click();
    await expect(page.getByText(/Approving in \d+s/)).toBeVisible();
    await page.getByRole('button', { name: 'Undo' }).click();
    await page.waitForTimeout(9_000);
    expect((await (await api.get(`/api/reviews/${review.id}`)).json()).status).toBe('pending');
});

test('the review answers to the keyboard', async ({ page }) => {
    const { review, api } = await seedReview('Keys');

    await page.goto(path(review.review_url));
    await outline(page);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    // The note takes the keys as soon as it opens, so typing never decides the review.
    await expect(note.getByRole('textbox', { name: 'Mark note' })).toBeFocused();
    await page.keyboard.type('a');
    await expect(page.getByText(/Approving in \d+s/)).toHaveCount(0);
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Saved with the keyboard.');
    await note.getByRole('textbox', { name: 'Mark note' }).press(process.platform === 'darwin' ? 'Meta+Enter' : 'Control+Enter');
    await expect(note).toBeHidden();

    await page.keyboard.press('j');
    await expect(page.locator('[id^="fb-mark-"]').first()).toHaveClass(/ring-key/);

    await page.keyboard.press('a');
    await expect(page.getByText(/Approving in \d+s/)).toBeVisible();
    await page.getByRole('button', { name: 'Send now' }).click();
    await expect.poll(async () => (await (await api.get(`/api/reviews/${review.id}`)).json()).status).toBe('approved');
});

test('clicking a mark opens it beside the shot', async ({ page }) => {
    const { review } = await seedReview('Open a mark');

    await page.goto(path(review.review_url));
    await outline(page);
    let note = page.getByRole('dialog', { name: 'Leave a note' });
    await note.getByRole('textbox', { name: 'Mark note' }).fill('The headline crowds the nav.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    // A click without a drag drops a spot: that one opens too.
    const shot = page.getByRole('img', { name: 'Screenshot 1' });
    const box = (await shot.boundingBox())!;
    await page.mouse.click(box.x + box.width * 0.8, box.y + box.height * 0.8);
    note = page.getByRole('dialog', { name: /Leave a note/ });
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Price needs a period.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();

    const m1 = page.getByRole('dialog', { name: 'Mark M1' });
    await page.getByRole('button', { name: 'Open mark M1' }).first().click();
    await expect(m1).toBeVisible();
    await expect(m1.getByText('The headline crowds the nav.')).toBeVisible();
    await expect(page).toHaveURL(/[?&]mark=\d+/);

    await page.keyboard.press('Escape');
    await expect(m1).toBeHidden();

    await page.getByRole('button', { name: 'Open mark M2' }).first().click();
    const m2 = page.getByRole('dialog', { name: 'Mark M2' });
    await expect(m2.getByText('Price needs a period.')).toBeVisible();

    // The card in the list opens its mark as well, and J steps along.
    await page.locator('[id^="fb-mark-"]').filter({ hasText: 'The headline crowds the nav.' }).getByText('The headline crowds the nav.').click();
    await expect(m1).toBeVisible();
    await expect(m2).toBeHidden();
    await page.keyboard.press('j');
    await expect(m2).toBeVisible();

    // A click on the shot puts the open mark away before it marks anything.
    await page.mouse.click(box.x + box.width * 0.05, box.y + box.height * 0.95);
    await expect(m2).toBeHidden();
    await expect(page.getByRole('dialog', { name: /Leave a note/ })).toBeHidden();
});

test('the screenshot picker lives with the preview and keeps keyboard focus', async ({ page }) => {
    const { review } = await seedReview('Two screenshots', { shots: 2 });
    await page.goto(path(review.review_url));

    const picker = page.getByRole('group', { name: 'Preview controls' }).getByRole('button', { name: /Screenshot: Shot/ });
    await expect(page.locator('header').getByRole('button', { name: /Screenshot: Shot/ })).toHaveCount(0);
    await picker.press('Enter');
    await expect(page.getByRole('menuitem', { name: 'Shot 1' })).toHaveAttribute('aria-current', 'true');
    await page.getByRole('menuitem', { name: 'Shot 2' }).click();
    await expect(page.getByRole('img', { name: 'Screenshot 2' })).toBeVisible();
    await expect(picker).toBeFocused();
    await expect(picker).toHaveAccessibleName('Screenshot: Shot 2');
});

test('the decision bar sits under the thumb on a phone @phone', async ({ page }) => {
    const { review } = await seedReview('On the go');
    await page.goto(path(review.review_url));

    await expect(page.getByRole('button', { name: 'Approve' }).last()).toBeInViewport();
    await expect(page.getByRole('navigation', { name: 'Review views' })).toBeInViewport();
});

test('a public submission shares a working guest link and guests can react', async ({ page, browser, context }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.goto('/new?kind=images');
    await page.locator('input[name="images[]"]').setInputFiles('tests/e2e/fixtures/shot.png');
    await page.getByRole('button', { name: 'Start the review', exact: true }).click();
    await expect(page).toHaveURL(/\/r\/[\w]+$/, { timeout: 20_000 });

    const feedback = page.getByRole('complementary', { name: 'Feedback' });
    const marks = feedback.getByRole('tab', { name: /^My marks/ });
    const hints = feedback.getByRole('tab', { name: /^Hints/ });
    await expect(page.getByRole('button', { name: 'Zoom out', exact: true })).toBeDisabled();
    await expect(marks).toHaveAttribute('aria-selected', 'true');
    await marks.press('ArrowRight');
    await expect(hints).toBeFocused();
    await expect(hints).toHaveAttribute('aria-selected', 'true');
    await expect(feedback.getByRole('tabpanel', { name: /^My marks/ })).toBeHidden();
    await page.keyboard.press('End');
    const brief = feedback.getByRole('tab', { name: 'Brief' });
    await expect(brief).toBeFocused();
    const briefPanel = feedback.getByRole('tabpanel', { name: 'Brief' });
    await briefPanel.getByRole('button', { name: 'Add brief' }).click();
    const briefInput = briefPanel.getByRole('textbox', { name: 'Review brief' });
    await expect(briefInput).toBeFocused();
    await briefInput.fill('Review the headline and the primary button.');
    await briefPanel.getByRole('button', { name: 'Save brief' }).click();
    await expect(briefPanel.getByText('Review the headline and the primary button.')).toBeVisible();
    await brief.press('Home');
    await expect(marks).toHaveAttribute('aria-selected', 'true');
    await expect.poll(() => page.getByRole('img', { name: 'Screenshot 1' }).evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);
    await outline(page);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Give the headline more room.');
    await note.getByRole('button', { name: 'Save mark' }).click();
    await expect(note).toBeHidden();
    await page.locator('[data-mark-id]').first().click();
    const thread = page.getByRole('dialog', { name: 'Mark M1' });
    await thread.getByPlaceholder('Reply…').fill('Try a shorter subtitle.');
    await thread.getByRole('button', { name: 'Reply', exact: true }).click();
    await expect(thread.getByText('Try a shorter subtitle.')).toBeVisible();
    await thread.getByRole('button', { name: 'Close mark' }).last().click();

    // With a mark open, sending it to an agent leads and Approve steps back.
    const drawerActions = page.locator('[data-drawer-handoff]');
    await expect(drawerActions.getByRole('button', { name: 'Send to agent' })).toBeInViewport();
    await expect(drawerActions.getByRole('button', { name: 'Approve' })).toBeVisible();

    await page.getByRole('button', { name: 'Share', exact: true }).click();
    await page.getByRole('button', { name: 'Copy link', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Guest link copied' })).toBeVisible();
    const guestLink = await page.evaluate(() => navigator.clipboard.readText());
    expect(guestLink).not.toBe(page.url());

    const guestContext = await browser.newContext();
    try {
        const guest = await guestContext.newPage();
        const response = await guest.goto(guestLink);
        expect(response?.ok()).toBeTruthy();
        const shot = guest.getByRole('img', { name: 'Screenshot 1' });
        await expect.poll(() => shot.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);
        await expect(guest.getByRole('button', { name: 'Share', exact: true })).toHaveCount(0);
        await guest.getByRole('tab', { name: 'Brief', exact: true }).click();
        const guestBrief = guest.getByRole('tabpanel', { name: 'Brief', exact: true });
        await expect(guestBrief.getByText('Review the headline and the primary button.')).toBeVisible();
        await expect(guestBrief.getByRole('button', { name: 'Edit brief' })).toHaveCount(0);
        await guest.locator('[data-mark-id]').first().click();
        const guestThread = guest.getByRole('dialog', { name: 'Mark M1' });
        await guestThread.getByRole('button', { name: 'Add reaction' }).click();
        await guestThread.getByRole('menuitem', { name: 'Like', exact: true }).click();
        await expect(guestThread.getByRole('button', { name: 'Like (1)' })).toHaveAttribute('aria-pressed', 'true');

        await guest.reload();
        await expect(guestThread.getByRole('button', { name: 'Like (1)' })).toHaveAttribute('aria-pressed', 'true');
        await guestThread.getByRole('button', { name: 'Like (1)' }).click();
        await expect(guestThread.getByRole('button', { name: 'Like (1)' })).toHaveCount(0);

        await guestThread.getByRole('button', { name: 'Close mark' }).last().click();
        await expect(guestThread).toBeHidden();
        const box = (await shot.boundingBox())!;
        await guest.mouse.click(box.x + box.width * 0.75, box.y + box.height * 0.75);
        const suggestion = guest.getByRole('dialog', { name: 'Suggest a change' });
        await suggestion.getByPlaceholder('Your name').fill('Alex');
        await suggestion.getByRole('textbox', { name: 'Mark note' }).fill('Use a shorter label.');
        await suggestion.getByRole('button', { name: 'Suggest', exact: true }).click();
        await expect(suggestion).toBeHidden();
        const guestPin = guest.locator('[data-finding]').first();
        await expect(guestPin).toBeVisible();
        await guestPin.click();
        await expect(guest.getByRole('tab', { name: /^Suggestions/ })).toHaveAttribute('aria-selected', 'true');
        await expect(guest.getByRole('tabpanel', { name: /^Suggestions/ }).getByText('Use a shorter label.')).toBeVisible();

        // The name is asked once.
        await guest.mouse.click(box.x + box.width * 0.25, box.y + box.height * 0.75);
        await expect(suggestion.getByText('Suggesting as Alex')).toBeVisible();
        await expect(suggestion.getByPlaceholder('Your name')).toBeHidden();
        await suggestion.getByRole('button', { name: 'Close note' }).click();
        await expect(suggestion).toBeHidden();

        page.once('dialog', (dialog) => dialog.accept());
        await page.getByRole('button', { name: 'New link', exact: true }).click();
        await expect(page.getByRole('status').filter({ hasText: 'New guest link ready' })).toBeVisible();
        const newLink = await page.getByLabel('Guest link', { exact: true }).inputValue();
        expect(newLink).not.toBe(guestLink);
        expect((await guest.goto(guestLink))?.status()).toBe(404);
        expect((await guest.goto(newLink))?.ok()).toBeTruthy();
    } finally {
        await guestContext.close();
    }

    // Sending asks for changes, then hands over one prompt that works in any chat.
    await page.keyboard.press('Escape');
    await page.locator('[data-drawer-handoff]').getByRole('button', { name: 'Send to agent' }).click();
    await page.getByRole('button', { name: 'Send now' }).click();
    const handoff = page.getByRole('dialog', { name: 'Changes sent. Now hand them over' });
    await expect(handoff).toBeVisible();
    await expect(handoff.getByRole('link', { name: /^Open in Claude/ })).toHaveAttribute('href', /prompt\.md/);
    await handoff.getByRole('button', { name: 'Copy prompt' }).click();
    await expect(handoff.getByRole('status').filter({ hasText: 'Prompt copied' })).toBeVisible();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toContain('Give the headline more room');
});

test('a personal feedback link opens the requested mark and puts the reply on its thread', async ({ page, browser }) => {
    const { review } = await seedReview('Checkout feedback');
    await page.goto(path(review.review_url));
    await outline(page);
    const note = page.getByRole('dialog', { name: 'Leave a note' });
    await note.getByRole('textbox', { name: 'Mark note' }).fill('Check the checkout button.');
    await note.getByRole('button', { name: 'Save mark' }).click();

    await page.getByRole('button', { name: 'Open mark M1' }).first().click();
    await page.getByRole('dialog', { name: 'Mark M1' }).getByRole('button', { name: 'Request feedback' }).click();
    const request = page.getByRole('dialog', { name: 'Request feedback' });
    await expect(request.getByText('Mark M1', { exact: true })).toBeVisible();
    await expect.poll(async () => {
        const bounds = await request.boundingBox();
        return bounds ? Math.round(bounds.x + bounds.width) : 0;
    }).toBe(page.viewportSize()!.width);
    await request.getByLabel('Reviewer name').fill('Maya');
    await request.getByLabel('What should they look at?').fill('Does this label tell you what happens next?');
    await request.getByRole('button', { name: 'Create personal link' }).click();
    const link = await request.getByRole('textbox', { name: /Personal feedback link/ }).inputValue();

    const guest = await browser.newPage({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    try {
        await guest.goto(link);
        await expect(guest.getByRole('img', { name: /focused on mark M1/ })).toBeVisible();
        await expect(guest.getByText('Does this label tell you what happens next?')).toBeVisible();
        await guest.getByLabel('Your name').fill('Maya');
        await guest.getByLabel('Your feedback').fill('I would use Continue to payment.');
        await guest.getByRole('button', { name: 'Send feedback' }).click();
        await expect(guest.getByText('Feedback sent')).toBeVisible();

        const desktop = page.viewportSize()!;
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(path(review.review_url) + '?feedback=1');
        await expect(request.getByText('Replied')).toBeVisible();
        await expect.poll(async () => Math.round((await request.boundingBox())?.width ?? 0)).toBe(390);
        await request.locator('summary').filter({ hasText: 'Maya' }).click();
        await expect(request.getByText('I would use Continue to payment.')).toBeVisible();

        await request.getByRole('button', { name: 'Close feedback panel' }).click();
        await page.setViewportSize(desktop);
        await page.getByRole('button', { name: 'Open mark M1' }).first().click();
        await expect(page.getByRole('dialog', { name: 'Mark M1' }).getByText('I would use Continue to payment.')).toBeVisible();
    } finally {
        await guest.close();
    }
});

test('a group request creates a separate link for each reviewer', async ({ page }) => {
    const { review } = await seedReview('Group feedback');
    await page.goto(path(review.review_url) + '?feedback=1');
    const drawer = page.getByRole('dialog', { name: 'Request feedback' });
    await drawer.getByText('A group', { exact: true }).click();
    await drawer.getByLabel('Reviewer names').fill('Maya\nJordan');
    await drawer.getByLabel('What should they look at?').fill('Is the main action clear?');
    await drawer.getByRole('button', { name: 'Create personal links' }).click();

    await expect(drawer.getByText('0 of 2 replied')).toBeVisible();
    const maya = await drawer.getByRole('textbox', { name: 'Personal feedback link for Maya' }).inputValue();
    await drawer.locator('summary').filter({ hasText: 'Jordan' }).click();
    const jordan = await drawer.getByRole('textbox', { name: 'Personal feedback link for Jordan' }).inputValue();
    expect(maya).not.toBe(jordan);
});
