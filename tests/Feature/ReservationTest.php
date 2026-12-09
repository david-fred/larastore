<?php

namespace Tests\Feature;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Department;
use App\Domains\Catalog\Models\Product;
use App\Domains\Catalog\Models\ProductVariant;
use App\Domains\Inventory\Actions\GetAvailableStock;
use App\Domains\Orders\Actions\CreateOrderFromCart;
use App\Domains\Orders\Actions\ExpirePendingOrders;
use App\Domains\Orders\Actions\HandleStripeCheckoutCompleted;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use RefreshDatabase;

    private function variant(int $stock): ProductVariant
    {
        $department = Department::create([
            'name' => 'Tech',
            'slug' => 'tech-'.Str::random(4),
            'active' => true,
        ]);

        $category = Category::create([
            'department_id' => $department->id,
            'name' => 'Phones',
            'slug' => 'phones-'.Str::random(4),
            'active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'title' => 'Phone',
            'slug' => 'phone-'.Str::random(6),
            'price_cents' => 10000,
            'quantity' => 0,
            'active' => true,
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'price_cents' => 10000,
            'quantity' => $stock,
        ]);
    }

    private function available(ProductVariant $variant): int
    {
        return app(GetAvailableStock::class)->handle([$variant->id])[$variant->id];
    }

    public function test_checkout_holds_stock_without_changing_the_balance(): void
    {
        $variant = $this->variant(5);
        session(['cart' => [$variant->id => 2]]);

        app(CreateOrderFromCart::class)->handle(User::factory()->create());

        $this->assertSame(5, $variant->fresh()->quantity);
        $this->assertSame(3, $this->available($variant));
    }

    public function test_the_last_unit_cannot_be_sold_twice(): void
    {
        $variant = $this->variant(1);
        $user = User::factory()->create();

        session(['cart' => [$variant->id => 1]]);
        app(CreateOrderFromCart::class)->handle($user);

        session(['cart' => [$variant->id => 1]]);

        $this->assertThrows(
            fn () => app(CreateOrderFromCart::class)->handle($user),
            ValidationException::class,
        );

        $this->assertSame(1, $variant->fresh()->quantity);
        $this->assertSame(0, $this->available($variant));
    }

    public function test_an_abandoned_checkout_releases_its_stock_and_expires_the_order(): void
    {
        $variant = $this->variant(2);
        session(['cart' => [$variant->id => 2]]);
        $order = app(CreateOrderFromCart::class)->handle(User::factory()->create());

        DB::table('stock_reservations')
            ->where('order_id', $order->id)
            ->update(['expires_at' => now()->subMinute()]);

        $expired = app(ExpirePendingOrders::class)->handle();

        $this->assertSame(1, $expired);
        $this->assertSame('expired', $order->fresh()->status);
        $this->assertSame(2, $this->available($variant));
        $this->assertSame(2, $variant->fresh()->quantity);
    }

    public function test_a_paid_order_turns_its_reservation_into_a_sale(): void
    {
        Mail::fake();
        $variant = $this->variant(5);
        session(['cart' => [$variant->id => 2]]);
        $order = app(CreateOrderFromCart::class)->handle(User::factory()->create());
        $order->update(['stripe_session_id' => 'cs_test_reserved']);

        app(HandleStripeCheckoutCompleted::class)->handle([
            'id' => 'cs_test_reserved',
            'amount_total' => $order->total_cents,
            'payment_intent' => 'pi_test_reserved',
        ]);

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(3, $variant->fresh()->quantity);
        $this->assertSame(3, $this->available($variant));
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'status' => 'fulfilled',
        ]);
    }

    public function test_a_payment_after_expiry_is_accepted_and_the_stock_is_taken(): void
    {
        Mail::fake();
        $variant = $this->variant(2);
        session(['cart' => [$variant->id => 2]]);
        $order = app(CreateOrderFromCart::class)->handle(User::factory()->create());
        $order->update(['stripe_session_id' => 'cs_test_late']);

        DB::table('stock_reservations')
            ->where('order_id', $order->id)
            ->update(['expires_at' => now()->subMinute()]);
        app(ExpirePendingOrders::class)->handle();

        app(HandleStripeCheckoutCompleted::class)->handle([
            'id' => 'cs_test_late',
            'amount_total' => $order->total_cents,
            'payment_intent' => 'pi_test_late',
        ]);

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(0, $variant->fresh()->quantity);
    }
}
