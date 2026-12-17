<?php

namespace App\Http\Controllers;

use App\Domains\Payments\Actions\ConnectVendorAccount;
use App\Domains\Payments\Actions\GetPayoutStatus;
use App\Domains\Payments\Actions\SyncConnectedAccount;
use App\Domains\Vendors\Actions\ApplyForVendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VendorApplicationController extends Controller
{
    public function create(Request $request): Response
    {
        $vendor = $request->user()->vendor;

        return Inertia::render('Vendor/Apply', [
            'vendor' => $vendor ? [
                'store_name' => $vendor->store_name,
                'status' => $vendor->status,
            ] : null,
            'payouts' => $vendor?->isApproved() ? app(GetPayoutStatus::class)->handle($vendor->id) : null,
        ]);
    }

    public function store(Request $request, ApplyForVendor $applyForVendor): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:100', 'unique:vendors,store_name'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $applyForVendor->handle($request->user(), $validated);

        return redirect()->route('vendor.apply');
    }

    public function startPayouts(Request $request, ConnectVendorAccount $connect): RedirectResponse
    {
        $vendor = $request->user()->vendor;

        abort_unless($vendor?->isApproved(), 403);

        // A plain redirect, not an Inertia one: Stripe's hosted form is outside the app
        $url = $connect->handle(
            $vendor->id,
            $request->user()->email,
            $vendor->store_name,
            route('vendor.payouts.return'),
            route('vendor.payouts.start'),
        );

        return redirect()->away($url);
    }

    public function returnFromStripe(Request $request, SyncConnectedAccount $sync): RedirectResponse
    {
        $vendor = $request->user()->vendor;

        abort_unless($vendor, 403);

        $sync->refresh($vendor->id);

        return redirect()->route('vendor.apply');
    }
}
