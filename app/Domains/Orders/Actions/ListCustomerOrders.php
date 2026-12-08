<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Orders\Models\Order;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class ListCustomerOrders
{
    public function handle(User $user, int $perPage = 10): LengthAwarePaginator
    {
        return Order::where('user_id', $user->id)
            ->whereIn('status', Order::PAID_STATUSES)
            ->with('items')
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }
}
