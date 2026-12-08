<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Domains\Orders\Actions\ConfirmCheckoutSuccess;
use App\Domains\Orders\Actions\CreateOrderFromCart;
use App\Domains\Orders\Actions\CreateStripeCheckout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function store(Request $request, CreateOrderFromCart $createOrder, CreateStripeCheckout $checkout)
    {
        $order = $createOrder->handle($request->user());

        $url = $checkout->handle($order);

        // Stripe is an external site, so Inertia needs a full redirect
        return Inertia::location($url);
    }

    public function success(Request $request, ConfirmCheckoutSuccess $confirm): Response
    {
        $order = $confirm->handle($request->user(), $request->query('session_id'));

        return Inertia::render('Checkout/Success', [
            'order' => $order ? [
                'reference' => $order->reference,
                'status' => $order->status,
                'total' => $order->total,
            ] : null,
        ]);
    }
}
