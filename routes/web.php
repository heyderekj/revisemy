<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AlternativeController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ConnectController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\FeedbackRequestController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\PdfReviewController;
use App\Http\Controllers\PolarWebhookController;
use App\Http\Controllers\ScreenshotController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SkillsController;
use App\Http\Controllers\SubmitReviewController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UseCaseController;
use App\Http\Controllers\WidgetController;
use App\Models\Review;
use App\Services\Capture\CaptureSettleScript;
use App\Services\ReviewPreview;
use App\Support\MarkBrief;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('home');
});

/*
 * Pages folded into others, kept as permanent redirects so old links and
 * search results land on the same content.
 */
foreach (['chatgpt' => 'chatgpt', 'claude' => 'claude', 'copilot' => 'vscode', 'cursor' => 'cursor', 'grok' => 'grok'] as $from => $host) {
    Route::permanentRedirect("/for/{$from}", "/connectors#{$host}");
}
foreach (['designers', 'product', 'engineers', 'founders'] as $audience) {
    Route::permanentRedirect("/for/{$audience}", "/for#{$audience}");
}
Route::permanentRedirect('/mcp-apps', '/connectors#mcp-apps');
Route::permanentRedirect('/webhooks', '/connectors#webhooks');

Route::get('/for', [UseCaseController::class, 'index']);
Route::get('/for/{slug}', [UseCaseController::class, 'show'])
    ->where('slug', '[a-z]+');

Route::get('/connectors', [GuideController::class, 'show'])
    ->defaults('slug', 'connectors');
Route::get('/second-opinion', [GuideController::class, 'show'])
    ->defaults('slug', 'second-opinion');
Route::get('/board', [GuideController::class, 'show'])
    ->defaults('slug', 'board');
Route::get('/guest-links', [GuideController::class, 'show'])
    ->defaults('slug', 'guest-links');
Route::get('/precise-marks', [GuideController::class, 'show'])
    ->defaults('slug', 'precise-marks');
Route::get('/live-page-review', [GuideController::class, 'show'])
    ->defaults('slug', 'live-page-review');
Route::get('/pdf-markup', [GuideController::class, 'show'])
    ->defaults('slug', 'pdf-markup');
Route::get('/decisions', [GuideController::class, 'show'])
    ->defaults('slug', 'decisions');
Route::get('/teams', [GuideController::class, 'show'])
    ->defaults('slug', 'teams');
Route::get('/skills', [SkillsController::class, 'index']);
Route::get('/skills/{slug}', [SkillsController::class, 'show'])
    ->where('slug', '[a-z]+(?:-[a-z]+)*');
Route::get('/changelog', [GuideController::class, 'show'])
    ->defaults('slug', 'changelog');

// The developer docs, from docs/developers/*.md.
Route::get('/docs', [DocsController::class, 'index']);
Route::get('/docs/{slug}', [DocsController::class, 'show'])->where('slug', '[a-z0-9-]+');

Route::get('/privacy', [LegalController::class, 'privacy']);
Route::get('/terms', [LegalController::class, 'terms']);

/*
 * Where an assistant signing in over OAuth is sent to "log in". Named login
 * because that is the route Passport looks for.
 */
Route::middleware('noindex')->group(function () {
    Route::get('/connect', [ConnectController::class, 'show'])->name('login');
    Route::post('/connect', [ConnectController::class, 'store'])->middleware('throttle:10,1')->name('connect');

    Route::get('/login', [AccountController::class, 'create'])->name('account.sign-in');
    Route::post('/login', [AccountController::class, 'store'])->middleware('throttle:5,1')->name('account.send');
    Route::get('/login/{token}', [AccountController::class, 'open'])->middleware('throttle:30,1')->where('token', '[A-Za-z0-9]{48}')->name('account.open');
    Route::post('/login/{token}', [AccountController::class, 'enter'])->middleware('throttle:10,1')->where('token', '[A-Za-z0-9]{48}')->name('account.enter');
    Route::post('/logout', [AccountController::class, 'destroy'])->name('account.sign-out');
    // The first links went out as /sign-in; keep them working.
    Route::redirect('/sign-in', '/login', 301);
    Route::get('/sign-in/{token}', fn (string $token) => redirect('/login/'.$token, 301))->where('token', '[A-Za-z0-9]{48}');

    Route::post('/team/invites', [TeamController::class, 'invite'])->middleware('throttle:20,1')->name('team.invites');
    Route::post('/team/invites/{invite}/cancel', [TeamController::class, 'cancel'])->whereNumber('invite')->name('team.invites.cancel');
    Route::post('/team/members/{member}/remove', [TeamController::class, 'remove'])->whereNumber('member')->name('team.members.remove');
    Route::post('/team/leave', [TeamController::class, 'leave'])->name('team.leave');
    Route::post('/workspaces/{workspace}/open', [TeamController::class, 'open'])->name('workspaces.open');
    Route::get('/invite/{token}', [TeamController::class, 'show'])->middleware('throttle:30,1')->where('token', '[A-Za-z0-9]{48}')->name('team.invite');
    Route::post('/invite/{token}', [TeamController::class, 'accept'])->middleware('throttle:10,1')->where('token', '[A-Za-z0-9]{48}')->name('team.accept');
});

// Start a review on the site, without an agent; its link hands it to one later.
Route::get('/new', [SubmitReviewController::class, 'show'])->name('reviews.new');
Route::post('/new', [SubmitReviewController::class, 'store'])->middleware('throttle:10,1')->name('reviews.submit');
Route::get('/new/{submission}', [SubmitReviewController::class, 'submission'])->middleware('throttle:120,1')->where('submission', '[A-Za-z0-9-]{16,64}')->name('reviews.submission');

// The feedback widget: getting one, and the scripts a site loads. The scripts
// go to other people's pages, so they take no session or cookies.
Route::get('/widget', [WidgetController::class, 'index'])->name('widget');
Route::middleware('noindex')->group(function () {
    Route::post('/widget', [WidgetController::class, 'store'])->middleware('throttle:10,1')->name('widget.store');
    Route::delete('/widget/{widget}', [WidgetController::class, 'destroy'])->whereNumber('widget')->name('widget.destroy');
});
Route::get('/widget.js', [WidgetController::class, 'script'])->withoutMiddleware('web')->name('widget.script');
Route::get('/widget/picture.js', [WidgetController::class, 'picture'])->withoutMiddleware('web')->name('widget.picture');
Route::get('/widget/figtree-{weight}.woff2', [WidgetController::class, 'font'])->withoutMiddleware('web')->whereIn('weight', ['400', '600'])->name('widget.font');

Route::get('/upgrade', [BillingController::class, 'upgrade'])->name('billing.upgrade');

// Checkout and billing pages are secret or signed: keep them out of search.
Route::middleware('noindex')->group(function () {
    Route::get('/billing/success', [BillingController::class, 'success'])->name('billing.success');
    Route::get('/billing/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
    Route::get('/billing/checkout/{workspace}', [BillingController::class, 'checkout'])
        ->middleware('signed')
        ->name('billing.checkout');
    Route::get('/billing/manage/{workspace}', [BillingController::class, 'manage'])
        ->middleware('signed')
        ->name('billing.manage');
    Route::post('/billing/manage/{workspace}/portal', [BillingController::class, 'portal'])
        ->middleware('signed')
        ->name('billing.portal');
    Route::post('/billing/manage/{workspace}/cancel', [BillingController::class, 'cancelSubscription'])
        ->middleware('signed')
        ->name('billing.cancel-subscription');
});
// Server to server, authenticated by its signature: no session, cookies or CSRF.
// (Left in the web group, every delivery would also write a sessions row.)
Route::post('/polar/webhook', PolarWebhookController::class)
    ->withoutMiddleware('web')
    ->name('polar.webhook');

Route::get('/alternatives', [AlternativeController::class, 'index']);
Route::get('/alternatives/{slug}', [AlternativeController::class, 'show'])
    ->where('slug', '[a-z0-9-]+');

Route::get('/llms.txt', [SeoController::class, 'llms']);
Route::get('/llms-full.txt', [SeoController::class, 'llmsFull']);
Route::get('/.well-known/mcp/server-card.json', [SeoController::class, 'serverCard']);
Route::get('/.well-known/mcp.json', [SeoController::class, 'serverCard']);

// OpenAI's plugin portal proves the domain by fetching this token as plain text.
Route::get('/.well-known/openai-apps-challenge', function () {
    $token = trim((string) config('revisemy.directory.openai_apps_challenge'));
    abort_if($token === '', 404);

    return response($token, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});
Route::get('/{path}.md', [SeoController::class, 'markdown'])->where('path', 'index|[a-z0-9-]+(/[a-z0-9-]+)?');
Route::get('/robots.txt', [SeoController::class, 'robots']);
Route::get('/sitemap.xml', [SeoController::class, 'sitemap']);

Route::get('/reviews', function () {
    return view('recent-reviews');
})->middleware('noindex')->name('reviews.index');

Route::prefix('feedback/{token}')->middleware('noindex')->group(function () {
    Route::get('/', [FeedbackRequestController::class, 'show'])->name('feedback.show');
    Route::post('/', [FeedbackRequestController::class, 'reply'])->middleware('throttle:20,1')->name('feedback.reply');
    Route::get('/shots/{screenshot}', [ScreenshotController::class, 'showForFeedback'])->name('feedback.screenshot');
});

// Review links carry their own title, state and first shot, so a link pasted
// into Slack or iMessage previews the review (App\Services\ReviewPreview).
Route::get('/r/{token}', function (string $token, ReviewPreview $preview) {
    return view('review', ['token' => $token, 'preview' => $preview->meta(Review::forLink($token) ?? abort(404), $token)]);
})->middleware('noindex')->name('reviews.show');

Route::get('/r/{token}/board', function (string $token, ReviewPreview $preview) {
    $review = Review::forLink($token) ?? abort(404);

    // The board is the owner's; a guest who follows a board link gets the review.
    if (! hash_equals((string) $review->token, $token)) {
        return redirect('/r/'.$token);
    }

    return view('review-board', ['token' => $token, 'preview' => $preview->meta($review, $token)]);
})->middleware('noindex')->name('reviews.board');

// The marks as one prompt for any coding agent (MarkBrief). Owner link only:
// it is the reviewer's own handoff, and it names the review link.
Route::get('/r/{token}/prompt.md', function (string $token) {
    $review = Review::forLink($token);

    abort_unless($review && hash_equals((string) $review->token, $token), 404);

    return response(MarkBrief::for($review), headers: [
        'Content-Type' => 'text/markdown; charset=utf-8',
        'Cache-Control' => 'private, no-store',
    ]);
})->middleware('noindex')->name('reviews.prompt');

Route::get('/marks/{annotation}/picture.jpg', [ScreenshotController::class, 'markPicture'])
    ->middleware(['signed', 'noindex'])
    ->name('marks.picture');

Route::get('/r/{token}/preview.jpg', [ScreenshotController::class, 'previewForReview'])
    ->middleware('noindex')
    ->name('reviews.preview');

Route::get('/r/{token}/original.pdf', [PdfReviewController::class, 'original'])
    ->middleware('noindex')->name('reviews.pdf.original');

Route::get('/r/{token}/annotated.pdf', [PdfReviewController::class, 'annotated'])
    ->middleware('noindex')->name('reviews.pdf.annotated');

Route::get('/pdf-assets/{group}/{name}', [PdfReviewController::class, 'asset'])
    ->where(['group' => 'cmaps|standard_fonts|wasm', 'name' => '[A-Za-z0-9_-]+\.(bcmap|ttf|pfb|wasm|js)'])
    ->name('pdf.assets');

Route::get('/r/{token}/shots/{screenshot}', [ScreenshotController::class, 'showForReview'])
    ->middleware('noindex')
    ->name('reviews.screenshot');

Route::get('/r/{token}/shots/{screenshot}/thumb', [ScreenshotController::class, 'thumbForReview'])
    ->middleware('noindex')
    ->name('reviews.screenshot.thumb');

// The element map collector, for an agent to run in its own browser on the
// page it screenshots (same code as the revisemy://capture/elements.js resource).
Route::get('/capture/elements.js', fn () => response(CaptureSettleScript::collector(), headers: [
    'Content-Type' => 'text/javascript; charset=utf-8',
    'Cache-Control' => 'public, max-age=3600',
    'Access-Control-Allow-Origin' => '*',
]))->middleware('noindex')->name('capture.elements');

Route::get('/capture/states.mjs', fn () => response(file_get_contents(resource_path('js/capture-states.mjs')), headers: [
    'Content-Type' => 'text/javascript; charset=utf-8',
    'Cache-Control' => 'public, max-age=3600',
    'Access-Control-Allow-Origin' => '*',
]))->middleware('noindex')->name('capture.states');

Route::get('/r/{token}/shots/{screenshot}/elements', [ScreenshotController::class, 'elementsForReview'])
    ->middleware('noindex')
    ->name('reviews.screenshot.elements');

Route::get('/r/{token}/shots/{screenshot}/live', [ScreenshotController::class, 'liveForReview'])
    ->middleware('noindex')
    ->name('reviews.screenshot.live');

Route::get('/shots/{screenshot}/elements', [ScreenshotController::class, 'elements'])
    ->middleware(['signed', 'noindex'])
    ->name('screenshots.elements');

Route::get('/shots/{screenshot}', [ScreenshotController::class, 'show'])
    ->middleware(['signed', 'noindex'])
    ->name('screenshots.show');

Route::get('/shots/{screenshot}/thumb', [ScreenshotController::class, 'thumb'])
    ->middleware(['signed', 'noindex'])
    ->name('screenshots.thumb');
