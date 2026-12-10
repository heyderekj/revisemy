<?php

namespace App\Exceptions;

use App\Models\Workspace;
use App\Services\CreditsService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class InsufficientCreditsException extends Exception
{
    public function __construct(
        public Workspace $workspace,
        public int $required,
        public int $remaining,
        string $message = '',
    ) {
        parent::__construct($message !== '' ? $message : $this->defaultMessage());
    }

    public function defaultMessage(): string
    {
        $grant = (int) config('billing.plans.free.credits', 40);

        if (config('billing.pricing_enabled')) {
            $pack = collect(config('billing.packs', []))->map(fn (array $p, string $key) => [...$p, 'key' => $key])->first();

            return sprintf(
                '[insufficient_credits] Need %d credit%s; %d remaining. Offer the human Plus ($%d/mo, %d credits/mo)%s, call create_checkout with their choice, and immediately paste share_markdown / checkout_url into the human-visible chat — do not only say “finish payment in the browser.”',
                $this->required,
                $this->required === 1 ? '' : 's',
                $this->remaining,
                (int) config('billing.plans.pro.price_usd', 10),
                (int) config('billing.plans.pro.credits', 150),
                $pack ? sprintf(' or a one-time %d-credit pack ($%d, product "%s")', $pack['credits'], $pack['price_usd'], $pack['key']) : '',
            );
        }

        return sprintf(
            '[insufficient_credits] Need %d credit%s; %d remaining. Credits renew monthly (%d/mo) — call get_billing for the refill date. Paid upgrade is paused.',
            $this->required,
            $this->required === 1 ? '' : 's',
            $this->remaining,
            $grant,
        );
    }

    /**
     * For hosts that keep billing out of apps (App\Support\McpHost): no
     * plans, prices or checkout, only when reviews come back.
     */
    public function refillMessage(): string
    {
        $ends = app(CreditsService::class)->summary($this->workspace)['credits_period_ends_at'] ?? null;
        $when = $ends ? 'on '.Carbon::parse($ends)->format('F j') : 'next month';

        return sprintf(
            '[insufficient_credits] This workspace has used its reviews for now (this one needs %d credit%s, %d left). They refill %s.',
            $this->required,
            $this->required === 1 ? '' : 's',
            $this->remaining,
            $when,
        );
    }

    /**
     * Without the upgrade hint, for the same hosts as refillMessage().
     *
     * @return array<string, mixed>
     */
    public function refillPayload(): array
    {
        return [
            'error' => 'insufficient_credits',
            'message' => $this->refillMessage(),
            'required' => $this->required,
            'credits_remaining' => $this->remaining,
            'next_action' => 'wait_for_refill',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $pricingEnabled = (bool) config('billing.pricing_enabled', false);

        return [
            'error' => 'insufficient_credits',
            'message' => $this->getMessage(),
            'required' => $this->required,
            'credits_remaining' => $this->remaining,
            'plan' => $this->workspace->plan,
            'next_action' => $pricingEnabled ? 'upgrade' : 'wait_for_refill',
            'hint' => $pricingEnabled
                ? 'Call create_checkout (product "plus", or a credit pack if already on Plus), then paste share_markdown into chat immediately. Never only say “finish payment in the browser.”'
                : 'Call get_billing for remaining credits and when the monthly pack refills. Paid Plus checkout is paused.',
        ];
    }

    public function render(Request $request): JsonResponse|false
    {
        if ($request->expectsJson() || $request->is('api/*') || $request->is('mcp/*')) {
            return response()->json($this->payload(), 402);
        }

        return false;
    }
}
