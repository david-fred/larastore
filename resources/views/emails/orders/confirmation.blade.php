<x-mail::message>
    # Thanks for your order, {{ $order->user->name }}

    Your payment was received. Your order reference is **{{ $order->reference }}**.

    <x-mail::table>
        | Item | Qty | Amount |
        |:--|:--:|--:|
        @foreach ($order->items as $item)
            | {{ $item->title }}@if ($item->variant_label && $item->variant_label !== 'Default') ({{ $item->variant_label }})@endif | {{ $item->quantity }} | ${{  \App\Support\Money::format($item->price_cents * $item->quantity)}} |
        @endforeach
    </x-mail::table>

    **Total: ${{ \App\Support\Money::format($order->total_cents) }}**

    Thanks,<br>
    {{ config('app.name') }}
</x-mail::message>
