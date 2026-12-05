{{-- The /new form streams ToolProgress steps until the review is ready. --}}
@php
    $sizes = collect(app(\App\Services\Capture\PageCaptureService::class)->viewports())
        ->map(function (array $viewport) {
            $name = explode('-', $viewport['label'], 2)[0];
            $device = match ($name) {
                'mobile' => 'phone',
                'tablet' => 'tablet',
                default => 'desktop',
            };

            return [
                'key' => $viewport['label'],
                'label' => $name === 'mobile' ? 'Phone' : ucfirst($name),
                'device' => $device,
                'width' => $viewport['width'],
            ];
        })
        ->sortBy(fn (array $size) => ['desktop' => 0, 'tablet' => 1, 'phone' => 2][$size['device']])
        ->values()
        ->all();
@endphp

<template x-teleport="body">
    <div
        x-show="open"
        x-cloak
        class="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-5"
        role="dialog"
        aria-modal="true"
        aria-labelledby="review-progress-title"
    >
        <div
            x-show="open"
            x-transition:enter="transition-opacity duration-200 ease-out-strong"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-150 ease-out"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="absolute inset-0 bg-black/55 backdrop-blur-sm"
            aria-hidden="true"
        ></div>

        <div
            x-show="open"
            x-trap.inert.noscroll="open"
            x-transition:enter="transition-[scale,opacity] duration-200 ease-out-strong"
            x-transition:enter-start="opacity-0 motion-safe:scale-[0.97]"
            x-transition:enter-end="opacity-100 motion-safe:scale-100"
            x-transition:leave="transition-opacity duration-150 ease-out"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="relative max-h-full w-full max-w-lg overflow-y-auto rounded-3xl border border-border bg-card shadow-2xl"
        >
            <div class="p-4 sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="review-progress-title" class="text-xl leading-tight font-semibold tracking-tight text-foreground sm:text-2xl" x-text="dialogTitle()"></h2>
                        <p x-show="state === 'working' && host" class="mt-2 flex min-w-0 items-center gap-1.5 text-sm text-muted-foreground">
                            <flux:icon.globe-alt variant="micro" class="size-4 shrink-0" />
                            <span class="truncate" x-text="host" :title="host"></span>
                        </p>
                    </div>
                    <span x-show="state === 'working'" class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-well px-2.5 py-1 text-xs font-medium text-muted-foreground tabular-nums">
                        <flux:icon.clock variant="micro" class="size-3.5" aria-hidden="true" />
                        <span class="sr-only">Elapsed time</span>
                        <span x-text="elapsedLabel()"></span>
                    </span>
                </div>

                <div x-show="state === 'working'">
                    <ol x-show="kind === 'link'" aria-label="Screenshot sizes" class="mt-5 grid grid-cols-3 gap-2 sm:gap-3">
                        <template x-for="shot in shots" :key="shot.key">
                            <li class="rm-capture-shot overflow-hidden rounded-xl border border-border bg-card" :data-state="shot.state">
                                <div class="rm-grid relative flex h-21 items-center justify-center overflow-hidden border-b border-border bg-well sm:h-26" aria-hidden="true">
                                    <div class="rm-capture-device relative flex flex-col justify-center gap-1 overflow-hidden rounded-md border border-current bg-card p-1.5" :data-device="shot.device">
                                        <span class="block h-1 w-2/3 rounded-full bg-current opacity-40"></span>
                                        <span class="block h-1 w-1/2 rounded-full bg-current opacity-25"></span>
                                        <span class="block h-3 w-full rounded-sm bg-current opacity-20"></span>
                                    </div>
                                    <span x-show="shot.state === 'done'" class="absolute top-1.5 right-1.5 grid size-5 place-items-center rounded-full bg-done-soft text-done-ink sm:top-2 sm:right-2">
                                        <flux:icon.check variant="micro" class="size-3.5" />
                                    </span>
                                    <span x-show="shot.state === 'failed'" class="absolute top-1.5 right-1.5 grid size-5 place-items-center rounded-full bg-problem-soft text-problem-ink sm:top-2 sm:right-2">
                                        <flux:icon.exclamation-circle variant="micro" class="size-3.5" />
                                    </span>
                                </div>
                                <div class="px-2 py-2.5 sm:px-3 sm:py-3">
                                    <p class="truncate text-sm font-semibold text-foreground" x-text="shot.label"></p>
                                    <p class="mt-0.5 text-xs text-muted-foreground tabular-nums" x-text="shot.width + ' px'"></p>
                                    <p class="mt-1.5 text-xs font-medium" :class="shot.state === 'done' ? 'text-done-ink' : shot.state === 'failed' ? 'text-problem-ink' : 'text-muted-foreground'" x-text="shotStatus[shot.state]"></p>
                                </div>
                            </li>
                        </template>
                    </ol>

                    <div class="mt-5 flex items-start gap-3" role="status" aria-live="polite" aria-atomic="true">
                        <span class="mt-px grid size-7 shrink-0 place-items-center rounded-full bg-key/20 text-accent-content" aria-hidden="true">
                            <flux:icon.camera x-show="kind === 'link' && stage !== 'save'" variant="micro" class="size-4" />
                            <flux:icon.document-check x-show="kind !== 'link' || stage === 'save'" variant="micro" class="size-4" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-foreground" x-text="progressTitle()"></p>
                            <p x-show="progressDetail()" class="mt-0.5 text-sm text-pretty text-muted-foreground" x-text="progressDetail()"></p>
                        </div>
                    </div>
                </div>

                <div x-show="state === 'failed'" role="alert">
                    <p class="mt-2 text-sm text-pretty text-muted-foreground" x-text="failure"></p>
                </div>
                <div x-show="state === 'lost'" role="alert">
                    <p class="mt-2 text-sm text-pretty text-muted-foreground">The review may still finish. Check <a href="/reviews" class="link">Your reviews</a> before trying again so you don’t spend credits twice.</p>
                </div>
                <button x-show="state !== 'working'" x-ref="progressBack" type="button" x-on:click="close()" class="btn-lit mt-5 inline-flex h-9 items-center justify-center rounded-full px-4 text-sm font-medium">Back to the form</button>
            </div>

            <div x-show="state === 'working'" class="border-t border-border bg-well px-4 py-3 text-xs text-pretty text-muted-foreground sm:px-6">
                You can close this tab. Find the finished review in <a href="/reviews" class="link">Your reviews</a>.
            </div>
        </div>
    </div>
</template>

@once
    <script>
        function reviewSubmit(kind) {
            const SIZES = @js($sizes);
            const STATUS = @js(route('reviews.submission', 'SUBMISSIONPLACEHOLDER'));
            // How long a dialog whose stream dropped keeps asking after the
            // press: longer than any capture's own budget.
            const FOLLOW_MS = 5 * 60 * 1000;
            const PREPARING = {
                images: 'Saving the screenshots',
                pdf: 'Rendering the slides',
                html: 'Rendering the email',
            };

            return {
                kind,
                busy: false,
                open: false,
                state: 'working',
                host: '',
                stage: '',
                shots: [],
                following: false,
                shotStatus: { waiting: 'Waiting', working: 'Capturing', done: 'Captured', failed: 'Unavailable' },
                errors: {},
                failure: '',
                elapsed: 0,
                timer: null,
                // Names this press, so the server can tell a resend of it
                // from a new one. Kept until the press has a clear answer.
                submission: null,

                dialogTitle() {
                    if (this.state === 'failed') return 'The review wasn’t made';
                    if (this.state === 'lost') return 'Lost the connection';
                    return this.kind === 'link' ? 'Capturing the page' : 'Making your review';
                },

                progressTitle() {
                    if (this.stage === 'save') return 'Saving your review';
                    if (this.kind !== 'link') return PREPARING[this.kind] || 'Preparing your file';
                    if (this.stage === 'open') return 'Opening the page';

                    const remaining = this.shots.filter((shot) => shot.state === 'working' || shot.state === 'waiting');
                    if (remaining.length === 1) return 'Finishing the ' + remaining[0].label.toLowerCase() + ' view';
                    if (remaining.length === 0) return 'Preparing your review';
                    return 'Taking screenshots';
                },

                progressDetail() {
                    if (this.following) return 'Reconnecting. Your review will open here when it’s ready.';
                    if (this.kind !== 'link') return '';
                    if (this.stage === 'open') return 'We’ll capture the full page at each screen size.';

                    const captured = this.shots.filter((shot) => shot.state === 'done').length;
                    if (this.stage === 'save') {
                        if (captured === 0) return 'You can add screenshots once the board opens.';
                        if (captured < this.shots.length) return 'Your board will include the screenshots we could capture.';
                        return 'Your board opens as soon as it’s ready.';
                    }
                    return captured + ' of ' + this.shots.length + ' sizes captured';
                },

                async start(event) {
                    const form = event.target;

                    if (!window.fetch || !window.ReadableStream) {
                        this.busy = true;
                        return;
                    }

                    event.preventDefault();
                    this.busy = true;
                    this.errors = {};
                    this.prepare(form);
                    this.open = true;
                    this.elapsed = 0;
                    const startedAt = Date.now();
                    this.timer = setInterval(() => this.elapsed = Math.floor((Date.now() - startedAt) / 1000), 1000);

                    this.submission ||= this.newSubmission();
                    const body = new FormData(form);
                    body.set('submission', this.submission);

                    let response;
                    try {
                        response = await fetch(form.action, {
                            method: 'POST',
                            body,
                            headers: { Accept: 'text/event-stream' },
                            credentials: 'same-origin',
                        });
                    } catch (e) {
                        // The post may have gone through before the network
                        // dropped, so ask how it went before saying so.
                        return this.follow();
                    }

                    const type = response.headers.get('Content-Type') || '';

                    if (response.status === 422 && type.includes('json')) {
                        const body = await response.json().catch(() => ({}));
                        this.errors = body.errors || {};
                        this.submission = null;
                        // A Turnstile answer works once; ask for a fresh one.
                        window.turnstile?.reset();
                        return this.close();
                    }

                    // This press is already making its review: follow it.
                    if (response.status === 409 && type.includes('json')) {
                        return this.follow();
                    }

                    // Throttled, an expired page, anything else: let the
                    // server answer the way it does without JS.
                    if (!response.ok || !type.includes('text/event-stream')) {
                        this.stop();
                        return form.submit();
                    }

                    await this.read(response.body.getReader());
                },

                prepare(form) {
                    const page = (form.querySelector('[name=page_url]') || {}).value || '';
                    this.state = 'working';
                    this.following = false;
                    this.host = '';
                    this.shots = [];
                    this.stage = 'render';
                    if (this.kind === 'link') {
                        try {
                            this.host = new URL(/^[a-z][a-z0-9+.-]*:\/\//i.test(page) ? page : 'https://' + page).hostname;
                        } catch (e) {}
                        this.stage = 'open';
                        this.shots = SIZES.map((size) => ({ ...size, state: 'waiting' }));
                    }
                },

                async read(reader) {
                    const decoder = new TextDecoder();
                    let buffer = '';

                    while (true) {
                        let chunk;
                        try {
                            chunk = await reader.read();
                        } catch (e) {
                            return this.follow();
                        }
                        if (chunk.done) {
                            return this.follow();
                        }

                        buffer += decoder.decode(chunk.value, { stream: true });
                        let end;
                        while ((end = buffer.indexOf('\n\n')) !== -1) {
                            const frame = buffer.slice(0, end);
                            buffer = buffer.slice(end + 2);
                            const line = frame.split('\n').find((l) => l.startsWith('data: '));
                            if (!line) {
                                continue;
                            }
                            let event;
                            try {
                                event = JSON.parse(line.slice(6));
                            } catch (e) {
                                continue;
                            }
                            if (this.handle(event)) {
                                return;
                            }
                        }
                    }
                },

                // The stream ended without an answer. The review is still
                // being made on the server (a closed connection doesn't stop
                // it), so ask after this press until it lands, fails, or the
                // server says the request making it died.
                async follow() {
                    const url = STATUS.replace('SUBMISSIONPLACEHOLDER', encodeURIComponent(this.submission || ''));
                    const until = Date.now() + FOLLOW_MS;
                    let unknown = 0;
                    this.following = true;

                    while (Date.now() < until) {
                        await new Promise((resolve) => setTimeout(resolve, 2500));

                        let status;
                        try {
                            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                            if (response.status === 404) {
                                // Never heard of: the post didn't arrive, or hasn't yet.
                                if (++unknown >= 4) {
                                    break;
                                }
                                continue;
                            }
                            if (!response.ok) {
                                continue;
                            }
                            status = await response.json();
                        } catch (e) {
                            continue;
                        }

                        unknown = 0;
                        (status.steps || []).forEach((step) => this.handle({ step }));
                        if (status.state === 'done' && status.done) {
                            return this.handle({ done: status.done });
                        }
                        if (status.state === 'failed') {
                            return this.handle({ errors: { form: status.error || '' } });
                        }
                        if (status.state === 'lost') {
                            break;
                        }
                    }

                    this.finish('lost');
                },

                newSubmission() {
                    if (window.crypto?.randomUUID) {
                        return window.crypto.randomUUID();
                    }
                    return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2);
                },

                // True once there's nothing more to wait for.
                handle(event) {
                    if (event.done) {
                        this.stop();
                        window.location.assign(event.done);
                        return true;
                    }
                    if (event.errors) {
                        this.failure = Object.values(event.errors)[0] || '';
                        this.submission = null;
                        this.finish('failed');
                        return true;
                    }

                    const step = event.step || '';
                    if (step === 'save') {
                        this.stage = 'save';
                        // Some capture drivers report only after all shots land.
                        this.shots.forEach((shot) => { if (shot.state !== 'failed') shot.state = 'done'; });
                    } else if (step === 'shoot' || step.startsWith('shoot:')) {
                        if (this.stage !== 'save') this.stage = 'shoot';
                        this.shots.forEach((shot) => {
                            if (shot.state === 'waiting' && (step === 'shoot' || step === 'shoot:' + shot.key)) shot.state = 'working';
                        });
                    } else {
                        const shot = this.shots.find(({ key }) => step === 'shot:' + key || step === 'failed:shot:' + key);
                        if (shot) {
                            if (this.stage === 'open') this.stage = 'shoot';
                            shot.state = step.startsWith('failed:') ? 'failed' : 'done';
                        }
                    }
                    return false;
                },

                finish(state) {
                    this.stop();
                    this.state = state;
                    this.$nextTick(() => this.$refs.progressBack?.focus());
                },

                stop() {
                    clearInterval(this.timer);
                    this.timer = null;
                },

                close() {
                    this.stop();
                    this.open = false;
                    this.busy = false;
                },

                // The message for a field, from the JSON a 422 sent back.
                error(field) {
                    const key = Object.keys(this.errors).find((k) => k === field || k.startsWith(field + '.'));
                    return key ? [].concat(this.errors[key])[0] : '';
                },

                elapsedLabel() {
                    const m = Math.floor(this.elapsed / 60);
                    const s = String(this.elapsed % 60).padStart(2, '0');
                    return m + ':' + s;
                },
            };
        }
    </script>
@endonce
