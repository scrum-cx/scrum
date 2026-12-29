<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingAndPlanLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_section_is_visible_only_to_managers_and_members_are_forbidden(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();

        $this->actingAs($manager)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Plan &amp; Subscription', false)
            ->assertSee('Subscribe to Plus');

        $this->actingAs($member)->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee('Subscribe to Plus')
            ->assertDontSee('Plan &amp; Subscription', false);

        $this->actingAs($member)->post(route('billing.checkout'))->assertForbidden();
        $this->actingAs($member)->get(route('billing.success', ['session_id' => 'cs_test_1']))->assertForbidden();
        $this->actingAs($member)->get(route('billing.cancel'))->assertForbidden();
        $this->actingAs($member)->delete(route('billing.cancel-subscription'))->assertForbidden();
    }

    public function test_free_manager_can_create_only_one_team_until_upgraded_to_plus(): void
    {
        $manager = User::factory()->manager()->create();

        // First team allowed on Free tier
        $this->actingAs($manager)
            ->post(route('teams.store'), ['name' => 'First Free Team'])
            ->assertRedirect();

        $this->assertSame(1, $manager->createdTeams()->count());

        // Second team blocked on Free tier
        $this->actingAs($manager)->get(route('teams.create'))
            ->assertOk()
            ->assertSee('Upgrade to Plus to create another team');

        $this->actingAs($manager)
            ->post(route('teams.store'), ['name' => 'Blocked Second Team'])
            ->assertRedirect(route('teams.create'))
            ->assertSessionHasErrors('plan');

        $this->assertSame(1, $manager->createdTeams()->count());

        // Upgrade manager to Plus -> second team succeeds
        $manager->forceFill([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ])->save();

        $this->actingAs($manager)->get(route('teams.create'))
            ->assertOk()
            ->assertSee('Plus: Unlimited teams');

        $this->actingAs($manager)
            ->post(route('teams.store'), ['name' => 'Second Plus Team'])
            ->assertRedirect();

        $this->assertSame(2, $manager->createdTeams()->count());
    }

    public function test_unconfigured_stripe_shows_clear_error_on_checkout(): void
    {
        config()->set('services.stripe.secret', '');
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)
            ->post(route('billing.checkout'))
            ->assertRedirect(route('profile.edit') . '#billing')
            ->assertSessionHasErrors('billing');
    }

    public function test_stripe_checkout_activates_plus_and_cancel_returns_to_free(): void
    {
        config()->set('services.stripe.secret', 'sk_test_fake_secret');
        config()->set('services.stripe.plus_price_id', '');
        config()->set('services.stripe.plus_amount_cents', 900);
        config()->set('services.stripe.currency', 'usd');

        $manager = User::factory()->manager()->create(['email' => 'boss@example.com']);
        $otherManager = User::factory()->manager()->create();

        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_123',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
            ], 200),
            'api.stripe.com/v1/checkout/sessions/cs_test_123*' => Http::response([
                'id' => 'cs_test_123',
                'status' => 'complete',
                'payment_status' => 'paid',
                'client_reference_id' => (string) $manager->id,
                'customer' => 'cus_test_123',
                'subscription' => [
                    'id' => 'sub_test_123',
                    'current_period_end' => now()->addMonth()->timestamp,
                ],
            ], 200),
            'api.stripe.com/v1/subscriptions/sub_test_123' => Http::response([
                'id' => 'sub_test_123',
                'status' => 'canceled',
            ], 200),
        ]);

        // 1. Checkout redirects to Stripe Checkout
        $this->actingAs($manager)
            ->post(route('billing.checkout'))
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        // 2. Another manager cannot hijack the session ID
        $this->actingAs($otherManager)
            ->get(route('billing.success', ['session_id' => 'cs_test_123']))
            ->assertForbidden();

        // 3. Returning manager gets upgraded to Plus
        $this->actingAs($manager)
            ->get(route('billing.success', ['session_id' => 'cs_test_123']))
            ->assertRedirect(route('profile.edit') . '#billing')
            ->assertSessionHas('billing_status');

        $manager->refresh();
        $this->assertTrue($manager->isPlus());
        $this->assertSame('cus_test_123', $manager->stripe_customer_id);
        $this->assertSame('sub_test_123', $manager->stripe_subscription_id);

        // Profile Settings now displays Cancel Subscription
        $this->actingAs($manager)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Plus Active')
            ->assertSee('Cancel Subscription');

        // 4. Cancel subscription calls Stripe DELETE & downgrades back to Free
        $this->actingAs($manager)
            ->delete(route('billing.cancel-subscription'))
            ->assertRedirect(route('profile.edit') . '#billing')
            ->assertSessionHas('billing_status');

        $manager->refresh();
        $this->assertFalse($manager->isPlus());
        $this->assertSame('free', $manager->plan_tier);
        $this->assertSame('canceled', $manager->subscription_status);
        $this->assertNull($manager->stripe_subscription_id);

        // Team settings shortcut points to Profile Settings billing section
        $team = Team::create(['name' => 'Alpha Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);

        $this->actingAs($manager)->get(route('teams.settings', $team))
            ->assertOk()
            ->assertSee(route('profile.edit') . '#billing', false);
    }

    public function test_unpaid_checkout_session_does_not_activate_plus(): void
    {
        config()->set('services.stripe.secret', 'sk_test_fake_secret');
        $manager = User::factory()->manager()->create();

        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_unpaid*' => Http::response([
                'id' => 'cs_unpaid',
                'status' => 'open',
                'payment_status' => 'unpaid',
                'client_reference_id' => (string) $manager->id,
            ], 200),
        ]);

        $this->actingAs($manager)
            ->get(route('billing.success', ['session_id' => 'cs_unpaid']))
            ->assertRedirect(route('profile.edit') . '#billing')
            ->assertSessionHasErrors('billing');

        $this->assertFalse($manager->fresh()->isPlus());
    }

    public function test_cancelling_plus_locks_extra_teams_and_resubscribing_unlocks_them(): void
    {
        $manager = User::factory()->manager()->create([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ]);
        $member = User::factory()->member()->create();
        $outsider = User::factory()->member()->create();

        // Manager creates Team 1 (oldest) and Team 2 while on Plus
        $firstTeam = Team::create([
            'name' => 'First Operational Team',
            'created_by' => $manager->id,
            'created_at' => now()->subDays(5),
        ]);
        TeamMember::create(['team_id' => $firstTeam->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $firstTeam->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $secondTeam = Team::create([
            'name' => 'Second Extra Team',
            'created_by' => $manager->id,
            'created_at' => now()->subDays(1),
        ]);
        TeamMember::create(['team_id' => $secondTeam->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $secondTeam->id, 'user_id' => $member->id, 'role' => 'Developer']);

        // Both teams are unlocked on Plus
        $this->assertFalse($firstTeam->isLocked());
        $this->assertFalse($secondTeam->isLocked());
        $this->actingAs($manager)->get(route('teams.show', $secondTeam))->assertOk();

        // Cancel subscription -> reverts to Free tier
        $this->actingAs($manager)
            ->delete(route('billing.cancel-subscription'))
            ->assertRedirect(route('profile.edit') . '#billing');

        $firstTeam->refresh();
        $secondTeam->refresh();
        $this->assertFalse($firstTeam->isLocked());
        $this->assertTrue($secondTeam->isLocked());

        // First team remains fully operational
        $this->actingAs($manager)->get(route('teams.show', $firstTeam))->assertOk();
        $this->actingAs($member)->get(route('teams.show', $firstTeam))->assertOk();
        $this->actingAs($manager)->get(route('teams.index'))
            ->assertOk()
            ->assertSee('First Operational Team')
            ->assertSee('Locked');

        // Second team & its sub-routes return 423 Locked for manager & member (and JSON 423 for AJAX)
        $this->actingAs($manager)->get(route('teams.show', $secondTeam))
            ->assertStatus(423)
            ->assertSee('Team Locked')
            ->assertSee('Re-subscribe to Plus');
        $this->actingAs($member)->get(route('teams.show', $secondTeam))
            ->assertStatus(423)
            ->assertSee('Team Locked')
            ->assertDontSee('Re-subscribe to Plus');
        $this->actingAs($manager)->get(route('teams.settings', $secondTeam))->assertStatus(423);
        $this->actingAs($member)->get(route('teams.messages.index', $secondTeam))->assertStatus(423);
        $this->actingAs($member)->getJson(route('teams.messages.feed', $secondTeam))->assertStatus(423);

        // Outsider still gets 403 (never leaks locked state)
        $this->actingAs($outsider)->get(route('teams.show', $secondTeam))->assertForbidden();

        // Re-subscribing to Plus immediately unlocks the second team with data intact
        $manager->forceFill([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ])->save();

        $this->assertFalse($secondTeam->fresh()->isLocked());
        $this->actingAs($manager)->get(route('teams.show', $secondTeam))->assertOk()->assertSee('Second Extra Team');
        $this->actingAs($member)->get(route('teams.show', $secondTeam))->assertOk()->assertSee('Second Extra Team');
    }
}
