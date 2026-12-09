<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Domains\Catalog\Actions\BulkUpdateVariants;
use App\Domains\Catalog\Models\ProductVariant;
use App\Domains\Inventory\Actions\SetStock;
use App\Domains\Inventory\Enums\StockReason;
use App\Support\Money;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $recordTitleAttribute = 'label';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('price')
                ->label('Price')
                ->required()
                ->numeric()
                ->minValue(0)
                ->prefix('$'),

            TextInput::make('quantity')
                ->label('Stock')
                ->required()
                ->numeric()
                ->minValue(0),

            TextInput::make('sku')
                ->label('SKU')
                ->maxLength(100)
                ->unique(ignoreRecord: true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')
                    ->label('Variant'),

                TextColumn::make('price_cents')
                    ->label('Price')
                    ->money('USD', divideBy: 100)
                    ->sortable(),

                TextColumn::make('quantity')
                    ->label('Stock')
                    ->sortable(),

                TextColumn::make('sku')
                    ->label('SKU'),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(function (ProductVariant $record, array $data) {
                        return DB::transaction(function () use ($record, $data) {
                            $record->update([
                                'price_cents' => Money::toCents($data['price']),
                                'sku' => $data['sku'] ?? null,
                            ]);

                            // Stock is never written directly. A manual change is recorded in the ledger.
                            app(SetStock::class)->handle(
                                $record->id,
                                (int) $data['quantity'],
                                StockReason::ManualAdjustment,
                                user: auth()->user(),
                            );

                            return $record->refresh();
                        });
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkEdit')
                        ->label('Bulk edit')
                        ->schema([
                            TextInput::make('price')
                                ->label('Set price')
                                ->numeric()
                                ->minValue(0)
                                ->prefix('$')
                                ->helperText('Leave blank to keep each variant\'s price.'),

                            Select::make('stock_mode')
                                ->label('Stock')
                                ->options([
                                    'set' => 'Set to',
                                    'add' => 'Adjust by (use minus to subtract)',
                                ])
                                ->default('set'),

                            TextInput::make('stock')
                                ->numeric()
                                ->integer()
                                ->helperText('Leave blank to keep each variant\'s stock.'),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $priceCents = filled($data['price'] ?? null) ? Money::toCents($data['price']) : null;
                            $stock = filled($data['stock'] ?? null) ? (int) $data['stock'] : null;

                            $updated = app(BulkUpdateVariants::class)->handle(
                                $records,
                                $priceCents,
                                $data['stock_mode'] ?? 'set',
                                $stock,
                                auth()->user(),
                            );

                            Notification::make()
                                ->title($updated > 0 ? "Updated {$updated} variants" : 'No changes entered')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }
}
