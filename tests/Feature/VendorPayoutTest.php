<?php

namespace Tests\Feature;

use App\Domains\Orders\Actions\HandleStripeCheckoutCompleted;
use App\Domains\Orders\Actions\MarkOrderShipped;
use App\Domains\Orders\Models\Order;
use App\Domains\Payments\Actions\ProcessReadyPayouts;
use App\Domains\Payments\Actions\ReverseVendorPayouts;
use App\Domains\Payments\Actions\SyncConnectedAccount;
use App\Domains\Payments\Contracts\ConnectGateway;
use App\Domains\Payments\Models\ConnectedAccount;
use App\Domains\Payments\Models\VendorPayout;
use App\Domains\Vendors\Models\Vendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

// Replaces Stripe in tests. Records what would have been sent, and can be told to fail.
class FakeConnectGateway implements ConnectGateway
{
    public array $transfers = [];

    public array $reversals = [];

    public bool $failTransfers = false;

    public bool $failReversals = false;

    public function createExpressAccount(string $email, string $storeName, int $vendorId): string
    {
        return "acct_fake_{$vendorId}";
    }

    public function createOnboardingLink(string $accountId, string $returnUrl, string $refreshUrl): string
    {
        return 'https://connect.stripe.test/onboard';
    }

    public function retrieveAccount(string $accountId): array
    {
        return ['id' => $accountId, 'payouts_enabled' => true, 'details_submitted' => true];
    }

    public function latestChargeFor(string $paymentIntentId): string
    {
        return 'ch_fake';
    }

    public function createTransfer(
        string $accountId,
        int $amountCents,
        string $chargeId,
        string $idempotencyKey,
        array $metadata,
    ): string {
        if ($this->failTransfers) {
            throw new \RuntimeException('Stripe is unavailable');
        }

        $this->transfers[] = ['account' => $accountId, 'amount' => $amountCents, 'charge' => $chargeId, 'key' => $idempotencyKey];

        return 'tr_fake_'.count($this->transfers);
    }

    public function createReversal(string $transferId, int $amountCents, string $idempotencyKey): void
    {
        if ($this->failReversals) {
            throw new \RuntimeException('Reversal refused');
        }

        $this->reversals[] = ['transfer' => $transferId, 'amount' => $amountCents, 'key' => $idempotencyKey];
    }
}

class VendorPayoutTest extends TestCase
{
    use RefreshDatabase;

    private FakeConnectGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->gateway = new FakeConnectGateway;
        $this->app->instance(ConnectGateway::class, $this->gateway);
    }

    private function seller(bool $payoutsEnabled = true): Vendor
    {
        $user = User::factory()->create();

        $vendor = Vendor::create([
            'user_id' => $user->id,
            'store_name' => 'Shop '.Str::random(6),
            'slug' => 'shop-'.Str::random(8),
            'status' => 'approved',
            'commission_rate' => 10,
            'approved_at' => now(),
        ]);

        if ($payoutsEnabled) {
            ConnectedAccount::create([
                'vendor_id' => $vendor->id,
                'stripe_account_id' => 'acct_'.Str::random(10),
                'payouts_enabled' => true,
                'details_submitted' => true,
            ]);
        }

        return $vendor;
    }

    // One seller item (10000) and one platform item (5000), total 15000
    private function paidOrder(Vendor $seller): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'reference' => 'LS-'.strtoupper(Str::random(8)),
            'status' => 'pending',
            'total_cents' => 15000,
            'stripe_session_id' => 'cs_'.Str::random(12),
        ]);

        $order->items()->create([
            'title' => 'Seller item',
            'variant_label' => 'Default',
            'vendor_id' => $seller->id,
            'price_cents' => 10000,
            'quantity' => 1,
        ]);

        $order->items()->create([
            'title' => 'Platform item',
            'variant_label' => 'Default',
            'vendor_id' => null,
            'price_cents' => 5000,
            'quantity' => 1,
        ]);

        app(HandleStripeCheckoutCompleted::class)->handle([
            'id' => $order->stripe_session_id,
            'amount_total' => 15000,
            'payment_intent' => 'pi_'.Str::random(10),
        ]);

        return $order->fresh();
    }

    public function test_a_paid_order_records_the_sellers_share_after_commission(): void
    {
        $seller = $this->seller();
        $order = $this->paidOrder($seller);

        $this->assertDatabaseHas('vendor_payouts', [
            'order_id' => $order->id,
            'vendor_id' => $seller->id,
            'gross_cents' => 10000,
            'commission_bps' => 1000,
            'commission_cents' => 1000,
            'amount_cents' => 9000,
            'status' => 'pending',
        ]);

        // The platform's own item creates no payout
        $this->assertSame(1, VendorPayout::count());
    }

    public function test_shipping_pays_the_seller_through_a_transfer(): void
    {
        $seller = $this->seller();
        $order = $this->paidOrder($seller);

        app(MarkOrderShipped::class)->handle($order);

        $this->assertCount(1, $this->gateway->transfers);
        $this->assertSame(9000, $this->gateway->transfers[0]['amount']);
        $this->assertSame('ch_fake', $this->gateway->transfers[0]['charge']);
        $this->assertDatabaseHas('vendor_payouts', [
            'order_id' => $order->id,
            'status' => 'transferred',
            'stripe_transfer_id' => 'tr_fake_1',
        ]);
    }

    public function test_a_seller_who_has_not_finished_onboarding_is_paid_once_enabled(): void
    {
        $seller = $this->seller(payoutsEnabled: false);
        $order = $this->paidOrder($seller);

        app(MarkOrderShipped::class)->handle($order);

        $this->assertCount(0, $this->gateway->transfers);
        $this->assertDatabaseHas('vendor_payouts', ['order_id' => $order->id, 'status' => 'pending']);
        $this->assertNotNull(VendorPayout::where('order_id', $order->id)->value('ready_at'));

        ConnectedAccount::create([
            'vendor_id' => $seller->id,
            'stripe_account_id' => 'acct_late',
            'payouts_enabled' => false,
            'details_submitted' => false,
        ]);

        app(SyncConnectedAccount::class)->handle('acct_late', true, true);

        $this->assertCount(1, $this->gateway->transfers);
        $this->assertDatabaseHas('vendor_payouts', ['order_id' => $order->id, 'status' => 'transferred']);
    }

    public function test_a_refund_takes_back_the_sellers_share_exactly_once(): void
    {
        $seller = $this->seller();
        $order = $this->paidOrder($seller);
        app(MarkOrderShipped::class)->handle($order);

        // Half the order is refunded: 9000 x 5000 / 15000 = 3000 comes back
        app(ReverseVendorPayouts::class)->handle($order->id, 15000, 5000);
        $this->assertCount(1, $this->gateway->reversals);
        $this->assertSame(3000, $this->gateway->reversals[0]['amount']);

        // The same refund seen again must not reverse anything twice
        app(ReverseVendorPayouts::class)->handle($order->id, 15000, 5000);
        $this->assertCount(1, $this->gateway->reversals);

        // The rest is refunded: the remaining 6000 comes back
        app(ReverseVendorPayouts::class)->handle($order->id, 15000, 15000);
        $this->assertCount(2, $this->gateway->reversals);
        $this->assertSame(6000, $this->gateway->reversals[1]['amount']);
        $this->assertDatabaseHas('vendor_payouts', ['order_id' => $order->id, 'reversed_cents' => 9000]);
    }

    public function test_a_failed_reversal_does_not_throw_and_the_next_refund_catches_up(): void
    {
        $seller = $this->seller();
        $order = $this->paidOrder($seller);
        app(MarkOrderShipped::class)->handle($order);

        $this->gateway->failReversals = true;
        app(ReverseVendorPayouts::class)->handle($order->id, 15000, 5000);

        $this->assertDatabaseHas('vendor_payouts', ['order_id' => $order->id, 'reversed_cents' => 0]);

        $this->gateway->failReversals = false;
        app(ReverseVendorPayouts::class)->handle($order->id, 15000, 5000);

        $this->assertDatabaseHas('vendor_payouts', ['order_id' => $order->id, 'reversed_cents' => 3000]);
    }

    public function test_a_failed_transfer_is_recorded_and_retried_successfully(): void
    {
        $seller = $this->seller();
        $order = $this->paidOrder($seller);

        $this->gateway->failTransfers = true;
        app(MarkOrderShipped::class)->handle($order);

        $this->assertDatabaseHas('vendor_payouts', ['order_id' => $order->id, 'status' => 'failed']);

        $this->gateway->failTransfers = false;
        app(ProcessReadyPayouts::class)->handle($seller->id);

        $this->assertDatabaseHas('vendor_payouts', ['order_id' => $order->id, 'status' => 'transferred']);
        $this->assertCount(1, $this->gateway->transfers);
    }
}
