<?php

namespace Tests\Feature;

use App\Domains\Orders\Mail\OrderConfirmation;
use App\Domains\Orders\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderConfirmationEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_shows_each_amount_once_and_renders_as_a_table(): void
    {
        $user = User::factory()->create(['name' => 'Ada']);

        $order = Order::create([
            'user_id' => $user->id,
            'reference' => 'LS-'.strtoupper(Str::random(8)),
            'status' => 'paid',
            'total_cents' => 96888,
        ]);

        $order->items()->create([
            'title' => 'iphone 16 ',
            'variant_label' => 'Black / 128GB',
            'price_cents' => 48444,
            'quantity' => 1,
        ]);

        $order->items()->create([
            'title' => 'iphone 16',
            'variant_label' => 'Ultramarine / 128GB',
            'price_cents' => 48444,
            'quantity' => 1,
        ]);

        $html = (new OrderConfirmation($order))->render();

        $this->assertStringContainsString('$484.44', $html);
        $this->assertStringContainsString('$968.88', $html);
        $this->assertStringNotContainsString('$$', $html);
        $this->assertStringNotContainsString('<pre', $html);
        $this->assertStringContainsString('iphone 16 (Black / 128GB)', $html);
    }
}
