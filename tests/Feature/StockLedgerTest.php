<?php

namespace Tests\Feature;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Department;
use App\Domains\Catalog\Models\Product;
use App\Domains\Catalog\Models\ProductVariant;
use App\Domains\Inventory\Actions\AdjustStock;
use App\Domains\Inventory\Actions\FindLedgerMismatches;
use App\Domains\Inventory\Actions\SetStock;
use App\Domains\Inventory\Enums\StockReason;
use App\Domains\Inventory\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function variant(): ProductVariant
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
            'quantity' => 0,
        ]);
    }

    private function ledgerTotal(ProductVariant $variant): int
    {
        return (int) StockMovement::where('product_variant_id', $variant->id)->sum('quantity_change');
    }

    public function test_an_adjustment_updates_the_balance_and_records_a_movement(): void
    {
        $variant = $this->variant();

        app(AdjustStock::class)->handle($variant->id, 10, StockReason::Opening);
        app(AdjustStock::class)->handle($variant->id, -3, StockReason::Sale, reference: 'LS-TEST');

        $this->assertSame(7, $variant->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'quantity_change' => -3,
            'quantity_after' => 7,
            'reason' => 'sale',
        ]);
    }

    public function test_a_manual_removal_cannot_take_stock_below_zero(): void
    {
        $variant = $this->variant();
        app(AdjustStock::class)->handle($variant->id, 2, StockReason::Opening);

        $this->assertThrows(
            fn () => app(AdjustStock::class)->handle($variant->id, -5, StockReason::ManualAdjustment),
            ValidationException::class,
        );

        $this->assertSame(2, $variant->fresh()->quantity);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_a_sale_that_exceeds_stock_is_recorded_and_visible(): void
    {
        $variant = $this->variant();
        app(AdjustStock::class)->handle($variant->id, 1, StockReason::Opening);

        app(AdjustStock::class)->handle($variant->id, -3, StockReason::Sale, allowNegative: true);

        $this->assertSame(-2, $variant->fresh()->quantity);
        $this->assertSame(-2, $this->ledgerTotal($variant));
    }

    public function test_set_stock_records_only_the_difference(): void
    {
        $variant = $this->variant();
        app(AdjustStock::class)->handle($variant->id, 5, StockReason::Opening);

        app(SetStock::class)->handle($variant->id, 9, StockReason::ManualAdjustment);

        $this->assertSame(9, $variant->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'quantity_change' => 4,
            'reason' => 'manual_adjustment',
        ]);
    }

    public function test_the_ledger_matches_the_balance_after_mixed_changes(): void
    {
        $variant = $this->variant();

        app(AdjustStock::class)->handle($variant->id, 10, StockReason::Opening);
        app(AdjustStock::class)->handle($variant->id, -4, StockReason::Sale);
        app(SetStock::class)->handle($variant->id, 20, StockReason::ManualAdjustment);
        app(AdjustStock::class)->handle($variant->id, -50, StockReason::BulkEdit, clamp: true);

        $this->assertSame(0, $variant->fresh()->quantity);
        $this->assertSame(0, $this->ledgerTotal($variant));
        $this->assertTrue(app(FindLedgerMismatches::class)->handle()->where('id', $variant->id)->isEmpty());
    }

    public function test_movements_cannot_be_edited_or_deleted(): void
    {
        $variant = $this->variant();
        $movement = app(AdjustStock::class)->handle($variant->id, 5, StockReason::Opening);

        // Both calls are cancelled by the model's listeners, so the row must survive unchanged
        $this->assertFalse($movement->update(['quantity_change' => 999]));
        $this->assertFalse($movement->delete());

        $this->assertDatabaseHas('stock_movements', [
            'id' => $movement->id,
            'quantity_change' => 5,
        ]);
    }
}
