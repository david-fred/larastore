<?php

namespace Tests\Feature;

use App\Domains\Orders\Models\Order;
use App\Domains\Payments\Actions\ClaimStripeEvent;
use App\Domains\Payments\Actions\SettleStripeEvent;
use App\Domains\Payments\Enums\ClaimResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.stripe.webhook_secret' => self::SECRET]);
    }

    private function send(array $event)
    {
        $payload = json_encode($event);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, self::SECRET);

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }

    private function order(string $status, string $paymentIntent, int $totalCents, ?string $sessionId = null): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'reference' => 'LS-'.strtoupper(Str::random(8)),
            'status' => $status,
            'total_cents' => $totalCents,
            'stripe_session_id' => $sessionId ?? 'cs_'.Str::random(10),
            'stripe_payment_intent_id' => $paymentIntent,
            'paid_at' => $status === 'paid' ? now() : null,
        ]);
    }

    private function refundEvent(string $eventId, string $paymentIntent, array $refunds): array
    {
        return [
            'id' => $eventId,
            'object' => 'event',
            'type' => 'charge.refunded',
            'data' => [
                'object' => [
                    'id' => 'ch_'.Str::random(10),
                    'object' => 'charge',
                    'payment_intent' => $paymentIntent,
                    'refunds' => [
                        'object' => 'list',
                        'data' => array_map(fn (array $refund) => $refund + [
                            'object' => 'refund',
                            'payment_intent' => $paymentIntent,
                        ], $refunds),
                    ],
                ],
            ],
        ];
    }

    public function test_an_unsigned_request_is_rejected(): void
    {
        $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '{"id":"evt_unsigned","type":"charge.refunded"}')->assertStatus(400);

        $this->assertDatabaseMissing('stripe_events', ['id' => 'evt_unsigned']);
    }

    public function test_a_checkout_event_marks_the_order_paid_once(): void
    {
        Mail::fake();
        $order = $this->order('pending', 'pi_checkout', 1000, 'cs_checkout_once');

        $event = [
            'id' => 'evt_checkout_once',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_checkout_once',
                'object' => 'checkout.session',
                'amount_total' => 1000,
                'payment_intent' => 'pi_checkout',
            ]],
        ];

        $this->send($event)->assertOk();
        $this->send($event)->assertOk()->assertSee('Already processed');

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertDatabaseHas('stripe_events', ['id' => 'evt_checkout_once', 'status' => 'processed']);
        Mail::assertQueuedCount(1);
    }

    public function test_a_repeated_refund_event_is_not_recorded_twice(): void
    {
        $order = $this->order('paid', 'pi_dup', 1000);
        $event = $this->refundEvent('evt_dup', 'pi_dup', [
            ['id' => 're_dup', 'amount' => 400, 'status' => 'succeeded'],
        ]);

        $this->send($event)->assertOk();
        $this->send($event)->assertOk()->assertSee('Already processed');

        $this->assertSame(1, $order->refunds()->count());
        $this->assertSame('partially_refunded', $order->fresh()->status);
    }

    public function test_a_dashboard_refund_is_recorded_on_the_order(): void
    {
        $order = $this->order('paid', 'pi_dashboard', 1000);

        $this->send($this->refundEvent('evt_dashboard', 'pi_dashboard', [
            ['id' => 're_dashboard', 'amount' => 1000, 'status' => 'succeeded'],
        ]))->assertOk();

        $this->assertDatabaseHas('refunds', [
            'order_id' => $order->id,
            'stripe_refund_id' => 're_dashboard',
            'amount_cents' => 1000,
            'status' => 'succeeded',
            'created_by' => null,
        ]);
        $this->assertSame('refunded', $order->fresh()->status);
    }

    public function test_a_refund_we_started_is_claimed_rather_than_duplicated(): void
    {
        $order = $this->order('paid', 'pi_claim', 1000);
        $order->refunds()->create([
            'amount_cents' => 400,
            'reason' => 'Damaged on arrival',
            'status' => 'pending',
            'created_by' => null,
        ]);

        $this->send($this->refundEvent('evt_claim', 'pi_claim', [
            ['id' => 're_claim', 'amount' => 400, 'status' => 'succeeded'],
        ]))->assertOk();

        $this->assertSame(1, $order->refunds()->count());
        $this->assertDatabaseHas('refunds', [
            'order_id' => $order->id,
            'stripe_refund_id' => 're_claim',
            'status' => 'succeeded',
        ]);
    }

    public function test_an_event_we_do_not_handle_is_stored_as_ignored(): void
    {
        $this->send([
            'id' => 'evt_other',
            'object' => 'event',
            'type' => 'customer.created',
            'data' => ['object' => ['id' => 'cus_1', 'object' => 'customer']],
        ])->assertOk();

        $this->assertDatabaseHas('stripe_events', ['id' => 'evt_other', 'status' => 'ignored']);
    }

    public function test_a_failed_event_is_retried_and_a_busy_one_asks_stripe_to_wait(): void
    {
        $claim = app(ClaimStripeEvent::class);
        $settle = app(SettleStripeEvent::class);

        $this->assertSame(ClaimResult::Process, $claim->handle('evt_retry', 'charge.refunded'));

        // Still in progress: a second delivery must wait, not run alongside it
        $this->assertSame(ClaimResult::Busy, $claim->handle('evt_retry', 'charge.refunded'));

        $settle->handle('evt_retry', 'failed', 'database unavailable');
        $this->assertSame(ClaimResult::Process, $claim->handle('evt_retry', 'charge.refunded'));

        $settle->handle('evt_retry', 'processed');
        $this->assertSame(ClaimResult::Skip, $claim->handle('evt_retry', 'charge.refunded'));
    }
}
