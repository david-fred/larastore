#!/usr/bin/env bash
# Moves the project into domains, one class per commit.
# A commit is made only after the tests pass. Re-running skips steps that are already done.
set -euo pipefail

cd "$(dirname "$0")/../.."

if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "You have uncommitted changes. Commit or stash them, then run this again."
    exit 1
fi

step() {
    local message="$1"
    shift

    php scripts/domains/refactor.php "$@"

    if [ -z "$(git status --porcelain --untracked-files=no)" ]; then
        echo "  nothing to change, skipped"
        return 0
    fi

    composer dump-autoload --quiet
    php artisan optimize:clear > /dev/null

    if ! php artisan test > /tmp/domain-step-test.log 2>&1; then
        echo ""
        echo "FAILED: ${message}"
        echo "The tests failed after this change. Nothing was committed for it."
        echo "Read /tmp/domain-step-test.log, fix the problem, then run:"
        echo "  git add -u && git commit -m \"${message}\""
        echo "Then run this script again to continue."
        exit 1
    fi

    git add -u
    git commit -q -m "${message}"
    echo "Committed: ${message}"
}

# Make every same-folder reference explicit first, so moves can't break them
step "Make same-folder class references explicit" imports

# Catalog: models and policy
step "Move Department into the Catalog domain" move 'App\Models\Department' 'App\Domains\Catalog\Models\Department'
step "Move Category into the Catalog domain" move 'App\Models\Category' 'App\Domains\Catalog\Models\Category'
step "Move Product into the Catalog domain" move 'App\Models\Product' 'App\Domains\Catalog\Models\Product'
step "Move ProductImage into the Catalog domain" move 'App\Models\ProductImage' 'App\Domains\Catalog\Models\ProductImage'
step "Move ProductVariationType into the Catalog domain" move 'App\Models\ProductVariationType' 'App\Domains\Catalog\Models\ProductVariationType'
step "Move ProductVariationOption into the Catalog domain" move 'App\Models\ProductVariationOption' 'App\Domains\Catalog\Models\ProductVariationOption'
step "Move ProductVariant into the Catalog domain" move 'App\Models\ProductVariant' 'App\Domains\Catalog\Models\ProductVariant'
step "Move ProductPolicy into the Catalog domain" move 'App\Policies\ProductPolicy' 'App\Domains\Catalog\Policies\ProductPolicy'
step "Attach ProductPolicy to Product explicitly" attach-policy 'App\Domains\Catalog\Models\Product' 'App\Domains\Catalog\Policies\ProductPolicy'

# Catalog actions
step "Move StoreProduct into the Catalog domain" move 'App\Actions\Products\StoreProduct' 'App\Domains\Catalog\Actions\StoreProduct'
step "Move UpdateProduct into the Catalog domain" move 'App\Actions\Products\UpdateProduct' 'App\Domains\Catalog\Actions\UpdateProduct'
step "Move ListActiveProducts into the Catalog domain" move 'App\Actions\Products\ListActiveProducts' 'App\Domains\Catalog\Actions\ListActiveProducts'
step "Move FindActiveProductBySlug into the Catalog domain" move 'App\Actions\Products\FindActiveProductBySlug' 'App\Domains\Catalog\Actions\FindActiveProductBySlug'
step "Move FindActiveVariant into the Catalog domain" move 'App\Actions\Products\FindActiveVariant' 'App\Domains\Catalog\Actions\FindActiveVariant'
step "Move SyncProductImages into the Catalog domain" move 'App\Actions\Products\SyncProductImages' 'App\Domains\Catalog\Actions\SyncProductImages'
step "Move SyncOptionImages into the Catalog domain" move 'App\Actions\Products\SyncOptionImages' 'App\Domains\Catalog\Actions\SyncOptionImages'
step "Move SyncProductVariationTypes into the Catalog domain" move 'App\Actions\Products\SyncProductVariationTypes' 'App\Domains\Catalog\Actions\SyncProductVariationTypes'
step "Move GenerateProductVariants into the Catalog domain" move 'App\Actions\Products\GenerateProductVariants' 'App\Domains\Catalog\Actions\GenerateProductVariants'
step "Move BulkUpdateVariants into the Catalog domain" move 'App\Actions\Products\BulkUpdateVariants' 'App\Domains\Catalog\Actions\BulkUpdateVariants'
step "Move ProductFormData into the Catalog domain" move 'App\Support\ProductFormData' 'App\Domains\Catalog\Support\ProductFormData'

# Vendors
step "Move Vendor into the Vendors domain" move 'App\Models\Vendor' 'App\Domains\Vendors\Models\Vendor'
step "Move ApplyForVendor into the Vendors domain" move 'App\Actions\Vendors\ApplyForVendor' 'App\Domains\Vendors\Actions\ApplyForVendor'
step "Move ApproveVendor into the Vendors domain" move 'App\Actions\Vendors\ApproveVendor' 'App\Domains\Vendors\Actions\ApproveVendor'
step "Move SuspendVendor into the Vendors domain" move 'App\Actions\Vendors\SuspendVendor' 'App\Domains\Vendors\Actions\SuspendVendor'

# Cart
step "Move AddToCart into the Cart domain" move 'App\Actions\Cart\AddToCart' 'App\Domains\Cart\Actions\AddToCart'
step "Move UpdateCartItem into the Cart domain" move 'App\Actions\Cart\UpdateCartItem' 'App\Domains\Cart\Actions\UpdateCartItem'
step "Move RemoveFromCart into the Cart domain" move 'App\Actions\Cart\RemoveFromCart' 'App\Domains\Cart\Actions\RemoveFromCart'
step "Move GetCartItems into the Cart domain" move 'App\Actions\Cart\GetCartItems' 'App\Domains\Cart\Actions\GetCartItems'

# Orders
step "Move Order into the Orders domain" move 'App\Models\Order' 'App\Domains\Orders\Models\Order'
step "Move OrderItem into the Orders domain" move 'App\Models\OrderItem' 'App\Domains\Orders\Models\OrderItem'
step "Move Refund into the Orders domain" move 'App\Models\Refund' 'App\Domains\Orders\Models\Refund'
step "Move CreateOrderFromCart into the Orders domain" move 'App\Actions\Orders\CreateOrderFromCart' 'App\Domains\Orders\Actions\CreateOrderFromCart'
step "Move ListCustomerOrders into the Orders domain" move 'App\Actions\Orders\ListCustomerOrders' 'App\Domains\Orders\Actions\ListCustomerOrders'
step "Move FindCustomerOrder into the Orders domain" move 'App\Actions\Orders\FindCustomerOrder' 'App\Domains\Orders\Actions\FindCustomerOrder'
step "Move MarkOrderShipped into the Orders domain" move 'App\Actions\Orders\MarkOrderShipped' 'App\Domains\Orders\Actions\MarkOrderShipped'
step "Move ConfirmCheckoutSuccess into the Orders domain" move 'App\Actions\Orders\ConfirmCheckoutSuccess' 'App\Domains\Orders\Actions\ConfirmCheckoutSuccess'
step "Move RefundOrder into the Orders domain" move 'App\Actions\Orders\RefundOrder' 'App\Domains\Orders\Actions\RefundOrder'
step "Move OrderConfirmation mail into the Orders domain" move 'App\Mail\OrderConfirmation' 'App\Domains\Orders\Mail\OrderConfirmation'

echo ""
echo "Domain refactor finished."
