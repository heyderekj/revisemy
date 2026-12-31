<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientCreditsException;
use App\Http\Controllers\Controller;
use App\Models\Annotation;
use App\Models\Widget;
use App\Services\WidgetInbox;
use App\Support\ElementMap;
use App\Support\FeedbackText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * What a site's widget posts. The key is public and the browser says where
 * it's posting from, so this keeps a widget to its own site and holds down
 * what one person, or one busy day, can put in the owner's reviews.
 */
class WidgetFeedbackController extends Controller
{
    public function store(Request $request, string $key, WidgetInbox $inbox): JsonResponse
    {
        $widget = Widget::query()->where('key', $key)->first();

        if (! $widget) {
            return $this->refuse('Feedback is turned off on this site.', 404);
        }

        if (! $widget->allowsOrigin($request->header('Origin'))) {
            return $this->refuse('This widget isn’t set up for this address.', 403);
        }

        $perPerson = 'widget:'.$widget->id.':'.$request->ip();
        $perDay = 'widget-day:'.$widget->id;

        if (RateLimiter::tooManyAttempts($perPerson, 6) || RateLimiter::tooManyAttempts($perDay, max(1, (int) config('revisemy.widget_per_day', 50)))) {
            return $this->refuse('That’s a lot of feedback at once. Try again in a little while.', 429);
        }

        $request->merge([
            'note' => is_string($request->input('note')) ? FeedbackText::sanitizeBody($request->input('note')) : null,
            'name' => is_string($request->input('name')) ? FeedbackText::sanitizeName($request->input('name')) : null,
        ]);

        $data = $request->validate([
            // A pen, words, or both: without either there's nothing to say.
            'feeling' => ['nullable', 'required_without:note', Rule::in([Annotation::PEN_LIKE, Annotation::PEN_DISLIKE])],
            'note' => ['nullable', 'string', 'max:2000'],
            'name' => FeedbackText::nameRules(required: false),
            'page' => ['required', 'string', 'max:2048', 'regex:#^https?://#i'],
            'picture' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'dpr' => ['nullable', 'numeric', 'between:0.5,4'],
            'elements' => ['nullable', 'string', 'max:'.ElementMap::MAX_BYTES],
            'strokes' => ['nullable', 'string', 'max:100000'],
        ], FeedbackText::nameMessages('name'));

        // The query can hold a sign-in link or an email address.
        $data['page'] = preg_replace('/[?#].*$/s', '', $data['page']);

        RateLimiter::hit($perPerson, 60);
        RateLimiter::hit($perDay, 86400);

        try {
            $inbox->receive($widget, $request->file('picture'), $data);
        } catch (InsufficientCreditsException) {
            // The visitor can't do anything about the owner's credits.
            return $this->refuse('This site can’t take feedback right now.', 503);
        }

        return response()->json(['sent' => true], 201);
    }

    protected function refuse(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
