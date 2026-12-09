<?php

namespace App\Filament\Resources\StockMovements\Tables;

use App\Domains\Inventory\Enums\StockReason;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StockMovementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime()
                    ->timezone(config('store.timezone'))
                    ->sortable(),

                TextColumn::make('variant_name')
                    ->label('Variant')
                    ->searchable(),

                TextColumn::make('quantity_change')
                    ->label('Change')
                    ->formatStateUsing(fn (int $state) => $state > 0 ? "+{$state}" : (string) $state)
                    ->color(fn (int $state) => $state > 0 ? 'success' : 'danger'),

                TextColumn::make('quantity_after')
                    ->label('Balance after')
                    ->sortable(),

                TextColumn::make('reason')
                    ->badge()
                    ->formatStateUsing(fn (StockReason $state) => $state->label()),

                TextColumn::make('reference')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('user.name')
                    ->label('By')
                    ->placeholder('System'),

                TextColumn::make('note')
                    ->limit(60)
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('reason')
                    ->options(collect(StockReason::cases())
                        ->mapWithKeys(fn (StockReason $reason) => [$reason->value => $reason->label()])
                        ->all()),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
