<?php

namespace Tests\Feature;

use App\Domains\Cart\Actions\AddToCart;
use App\Domains\Cart\Actions\GetCartItems;
use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Department;
use App\Domains\Catalog\Models\Product;
use App\Domains\Catalog\Models\ProductVariant;
use App\Domains\Inventory\Actions\AdjustStock;
use App\Domains\Inventory\Enums\StockReason;
use App\Domains\Orders\Actions\CreateOrderFromCart;
use App\Domains\Orders\Actions\HandleStripeCheckoutCompleted;
use App\Domains\Orders\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CartAndCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function variant(int $priceCents, int $stock): ProductVariant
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
            'price_cents' => $priceCents,
            'quantity' => 0,
            'active' => true,
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'price_cents' => $priceCents,
            'quantity' => $stock,
        ]);
    }

    private function pendingOrder(User $user, ProductVariant $variant, int $quantity, string $sessionId): Order
    {
        $order = Order::create([
            'user_id' => $user->id,
            'reference' => 'LS-'.strtoupper(Str::random(8)),
            'status' => 'pending',
            'total_cents' => $variant->price_cents * $quantity,
            'stripe_session_id' => $sessionId,
        ]);

        $order->items()->create([
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->id,
            'title' => 'Phone',
            'variant_label' => 'Default',
            'price_cents' => $variant->price_cents,
            'quantity' => $quantity,
        ]);

        return $order;
    }

    public function test_cart_refuses_more_than_the_stock(): void
    {
        $variant = $this->variant(28894, 5);
        session(['cart' => []]);

        $this->assertThrows(
            fn () => app(AddToCart::class)->handle($variant->id, 6),
            ValidationException::class,
        );
    }

    public function test_cart_subtotal_is_exact_in_cents(): void
    {
        $variant = $this->variant(1999, 10);
        session(['cart' => [$variant->id => 3]]);

        $result = app(GetCartItems::class)->handle();

        $this->assertSame('59.97', $result['subtotal']);
        $this->assertSame('19.99', $result['items']->first()['price']);
    }

    public function test_creating_an_order_sums_cents_and_leaves_stock_alone(): void
    {
        $variant = $this->variant(28894, 5);
        $user = User::factory()->create();
        session(['cart' => [$variant->id => 2]]);

        $order = app(CreateOrderFromCart::class)->handle($user);

        $this->assertSame(57788, $order->total_cents);
        $this->assertSame(5, $variant->fresh()->quantity);
    }

    public function test_paid_webhook_marks_the_order_and_takes_stock_when_the_amount_matches(): void
    {
        Mail::fake();
        $variant = $this->variant(28894, 5);
        $user = User::factory()->create();
        $order = $this->pendingOrder($user, $variant, 2, 'cs_test_match');

        app(HandleStripeCheckoutCompleted::class)->handle([
            'id' => 'cs_test_match',
            'amount_total' => 57788,
            'payment_intent' => 'pi_test_match',
        ]);

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(3, $variant->fresh()->quantity);
    }

    public function test_paid_webhook_changes_nothing_when_the_amount_differs(): void
    {
        Mail::fake();
        $variant = $this->variant(28894, 5);
        $user = User::factory()->create();
        $order = $this->pendingOrder($user, $variant, 2, 'cs_test_mismatch');

        app(HandleStripeCheckoutCompleted::class)->handle([
            'id' => 'cs_test_mismatch',
            'amount_total' => 1,
            'payment_intent' => 'pi_test_mismatch',
        ]);

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(5, $variant->fresh()->quantity);
    }

    public function test_a_sale_is_recorded_in_the_ledger(): void
    {
        $variant = $this->variant(100, 2);

        app(AdjustStock::class)->handle($variant->id, -2, StockReason::Sale, allowNegative: true);

        $this->assertSame(0, $variant->fresh()->quantity);
    }
}
