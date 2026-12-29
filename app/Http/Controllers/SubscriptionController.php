<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\StripeSubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly StripeSubscriptionService $stripe
    ) {}

    public function checkout(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        if ($user->isPlus()) {
            return redirect()
                ->to(route('profile.edit') . '#billing')
                ->with('billing_status', 'Your account is already on the Plus plan.');
        }

        if (! $this->stripe->isConfigured()) {
            return redirect()
                ->to(route('profile.edit') . '#billing')
                ->withErrors(['billing' => 'Stripe is not configured yet. Add STRIPE_SECRET in .env and restart the server.']);
        }

        $successUrl = route('billing.success') . '?session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl = route('billing.cancel');

        $session = $this->stripe->createPlusCheckoutSession($user, $successUrl, $cancelUrl);

        if (! $session) {
            return redirect()
                ->to(route('profile.edit') . '#billing')
                ->withErrors(['billing' => 'Could not start Stripe Checkout. Verify your STRIPE_SECRET key in .env and try again.']);
        }

        session(['stripe_pending_checkout_session_id' => $session['id']]);

        return redirect()->away($session['url']);
    }

    public function success(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        $sessionId = trim((string) $request->query('session_id', ''));
        if ($sessionId === '' || ! str_starts_with($sessionId, 'cs_')) {
            return redirect()
                ->to(route('profile.edit') . '#billing')
                ->withErrors(['billing' => 'Missing or invalid Stripe Checkout session ID.']);
        }

        $checkoutSession = $this->stripe->retrieveCheckoutSession($sessionId);
        if (! $checkoutSession) {
            return redirect()
                ->to(route('profile.edit') . '#billing')
                ->withErrors(['billing' => 'Could not verify your payment with Stripe. Please try again.']);
        }

        $ownerRef = (string) ($checkoutSession['client_reference_id'] ?? $checkoutSession['metadata']['user_id'] ?? '');
        if ($ownerRef !== (string) $user->id) {
            abort(403);
        }

        $status = (string) ($checkoutSession['status'] ?? '');
        $paymentStatus = (string) ($checkoutSession['payment_status'] ?? '');

        if ($status !== 'complete' || ! in_array($paymentStatus, ['paid', 'no_payment_required'], true)) {
            return redirect()
                ->to(route('profile.edit') . '#billing')
                ->withErrors(['billing' => 'Payment has not completed yet. Your account remains on the Free plan.']);
        }

        $subscription = $checkoutSession['subscription'] ?? null;
        $subscriptionId = is_array($subscription)
            ? ($subscription['id'] ?? null)
            : (is_string($subscription) ? $subscription : null);
        $customerId = is_string($checkoutSession['customer'] ?? null)
            ? $checkoutSession['customer']
            : null;

        $periodEnd = null;
        if (is_array($subscription) && ! empty($subscription['current_period_end'])) {
            $periodEnd = Carbon::createFromTimestamp((int) $subscription['current_period_end']);
        }

        $user->forceFill([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
            'stripe_customer_id' => $customerId ?: $user->stripe_customer_id,
            'stripe_subscription_id' => $subscriptionId,
            'subscription_ends_at' => $periodEnd,
        ])->save();

        session()->forget('stripe_pending_checkout_session_id');

        return redirect()
            ->to(route('profile.edit') . '#billing')
            ->with('billing_status', 'Welcome to Scrum Plus! You can now create unlimited teams.');
    }

    public function cancelCheckout(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isManager(), 403);

        session()->forget('stripe_pending_checkout_session_id');

        return redirect()
            ->to(route('profile.edit') . '#billing')
            ->with('billing_notice', 'Checkout was cancelled. Your account remains on the Free plan.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        if (! $user->isPlus()) {
            return redirect()
                ->to(route('profile.edit') . '#billing')
                ->with('billing_notice', 'Your account is already on the Free plan.');
        }

        if ($user->stripe_subscription_id) {
            if (! $this->stripe->isConfigured()) {
                return redirect()
                    ->to(route('profile.edit') . '#billing')
                    ->withErrors(['billing' => 'Stripe is not configured yet. Add STRIPE_SECRET in .env before cancelling an active Stripe subscription.']);
            }

            $cancelled = $this->stripe->cancelSubscription($user->stripe_subscription_id);
            if (! $cancelled) {
                return redirect()
                    ->to(route('profile.edit') . '#billing')
                    ->withErrors(['billing' => 'Could not cancel your subscription with Stripe. Please try again.']);
            }
        }

        $user->forceFill([
            'plan_tier' => User::PLAN_FREE,
            'subscription_status' => 'canceled',
            'stripe_subscription_id' => null,
            'subscription_ends_at' => now(),
        ])->save();

        return redirect()
            ->to(route('profile.edit') . '#billing')
            ->with('billing_status', 'Your Plus subscription has been cancelled. Your account is now on the Free plan.');
    }
}
