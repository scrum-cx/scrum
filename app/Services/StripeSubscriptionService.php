<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StripeSubscriptionService
{
    private const API_BASE = 'https://api.stripe.com/v1';

    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    public function isTestMode(): bool
    {
        return str_starts_with((string) config('services.stripe.secret'), 'sk_test_');
    }

    public function monthlyPriceLabel(): string
    {
        $amountCents = max(100, (int) config('services.stripe.plus_amount_cents', 900));
        $currency = strtoupper((string) config('services.stripe.currency', 'usd'));
        $formatted = number_format($amountCents / 100, 2);

        $symbol = match ($currency) {
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            default => $currency . ' ',
        };

        return "{$symbol}{$formatted}/month";
    }

    /**
     * Create a Stripe Checkout Session for the optional Plus monthly subscription.
     *
     * @return array{id: string, url: string}|null
     */
    public function createPlusCheckoutSession(User $user, string $successUrl, string $cancelUrl): ?array
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            return null;
        }

        $priceId = trim((string) config('services.stripe.plus_price_id', ''));
        $amountCents = max(100, (int) config('services.stripe.plus_amount_cents', 900));
        $currency = strtolower((string) config('services.stripe.currency', 'usd'));

        $payload = [
            'mode' => 'subscription',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $user->id,
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_tier' => User::PLAN_PLUS,
            ],
            'subscription_data' => [
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'plan_tier' => User::PLAN_PLUS,
                ],
            ],
        ];

        if ($user->stripe_customer_id) {
            $payload['customer'] = $user->stripe_customer_id;
        } else {
            $payload['customer_email'] = $user->email;
        }

        if ($priceId !== '') {
            $payload['line_items'] = [
                [
                    'price' => $priceId,
                    'quantity' => 1,
                ],
            ];
        } else {
            $payload['line_items'] = [
                [
                    'price_data' => [
                        'currency' => $currency,
                        'unit_amount' => $amountCents,
                        'recurring' => [
                            'interval' => 'month',
                        ],
                        'product_data' => [
                            'name' => 'Scrum Plus Plan',
                            'description' => 'Create unlimited teams under your manager account.',
                        ],
                    ],
                    'quantity' => 1,
                ],
            ];
        }

        try {
            $response = Http::withBasicAuth($secret, '')
                ->asForm()
                ->timeout(20)
                ->post(self::API_BASE . '/checkout/sessions', $payload);

            if (! $response->successful()) {
                Log::warning('Stripe checkout session creation failed.', [
                    'status' => $response->status(),
                    'error' => $response->json('error.message'),
                ]);

                return null;
            }

            $id = (string) $response->json('id');
            $url = (string) $response->json('url');

            if ($id === '' || $url === '') {
                return null;
            }

            return [
                'id' => $id,
                'url' => $url,
            ];
        } catch (\Throwable $e) {
            Log::warning('Stripe checkout session exception.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Retrieve a Checkout Session from Stripe with expanded subscription details.
     *
     * @return array<string, mixed>|null
     */
    public function retrieveCheckoutSession(string $sessionId): ?array
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '' || ! str_starts_with($sessionId, 'cs_')) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($secret, '')
                ->timeout(20)
                ->get(self::API_BASE . '/checkout/sessions/' . urlencode($sessionId), [
                    'expand' => ['subscription'],
                ]);

            if (! $response->successful()) {
                Log::warning('Stripe checkout session retrieval failed.', [
                    'status' => $response->status(),
                    'error' => $response->json('error.message'),
                ]);

                return null;
            }

            $data = $response->json();

            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            Log::warning('Stripe checkout retrieval exception.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Cancel an active Stripe subscription immediately.
     */
    public function cancelSubscription(string $subscriptionId): bool
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '' || ! str_starts_with($subscriptionId, 'sub_')) {
            return false;
        }

        try {
            $response = Http::withBasicAuth($secret, '')
                ->timeout(20)
                ->delete(self::API_BASE . '/subscriptions/' . urlencode($subscriptionId));

            if ($response->successful()) {
                return true;
            }

            // If subscription was already deleted/canceled in Stripe, treat gracefully
            if ($response->status() === 404) {
                return true;
            }

            Log::warning('Stripe subscription cancellation failed.', [
                'status' => $response->status(),
                'error' => $response->json('error.message'),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::warning('Stripe subscription cancellation exception.', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
