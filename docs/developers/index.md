---
title: What's ReviseMy
nav: What's ReviseMy
description: Visual feedback for your agent's work. Your agent sends a review link, you mark what matters, and it reads your marks as work.
order: 0
icon: book-open
group: Get started
---

ReviseMy is visual feedback for your agent's work. Your agent captures what it made, a web page, an app screen, a PDF or an email, and sends you a review link. You mark what should change, then approve or ask for changes. Your agent reads your marks as work and keeps going until you approve.

Nobody signs up. The review link is the whole login. [Start a review](/new) to try it, or [connect your agent](/connectors).

## What it does

**You point, it fixes.** A mark sits on the exact spot, area or element, with that element's styles attached, so your agent changes the right thing. See [Precise marks](/precise-marks).

**Nothing gets lost between passes.** Each round of fixes comes back as a new pass with before and after, and every mark moves from open to verified on the board. See [The board](/board).

**Clients can mark it up too.** Send a guest link. Guests mark and reply without an account, and you decide what counts. See [Guest links](/guest-links).

**Agents can drive it.** Any agent that speaks MCP can open a review, wait for you and read back one next step. Scripts and CI use the REST API and a webhook. See the [developer overview](/docs/developers).

**A person decides.** The second opinion offers hints. Only a person's marks, and a person's approval, count. See [Second opinion](/second-opinion).

## Words we use

| Word | What it means |
| --- | --- |
| Review | One piece of work you're looking at, with its own link. |
| Pass | One round of it. Each set of fixes opens the next pass. |
| Mark | A note on a spot: must fix, nice to have, question or keep this. |
| Board | Every mark by where it stands: open, in progress, resolved, verified. |
| Guest link | A link that lets someone else mark and reply, no account needed. |
| Try token | What your agent uses to open reviews. Connecting gets you one. |

## Your first review

Without an agent, paste a link or add a file at [/new](/new), mark it up, then paste the review link to your agent when you want the fixes made.

With an agent, connect ReviseMy once, then ask:

```text
Run a design checkup on the page I just changed and send me the review link.
```

## Getting help

Something not working, or a question these pages don't answer? [Open an issue on GitHub](https://github.com/heyderekj/revisemy/issues) and we'll take a look.
