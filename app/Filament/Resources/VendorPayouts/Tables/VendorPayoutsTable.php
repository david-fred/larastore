<?php

namespace App\Filament\Resources\VendorPayouts\Tables;

use App\Domains\Payments\Models\VendorPayout;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class VendorPayoutsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_reference')
                    ->label('Order')
                    ->searchable(),

                TextColumn::make('vendor_name')
                    ->label('Seller')
                    ->searchable(),

                TextColumn::make('gross_cents')
                    ->label('Sold')
                    ->money('USD', divideBy: 100),

                TextColumn::make('commission_cents')
                    ->label('Commission')
                    ->money('USD', divideBy: 100),

                TextColumn::make('amount_cents')
                    ->label('Seller share')
                    ->money('USD', divideBy: 100),

                TextColumn::make('reversed_cents')
                    ->label('Reversed')
                    ->money('USD', divideBy: 100),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        VendorPayout::TRANSFERRED => 'success',
                        VendorPayout::FAILED => 'danger',
                        VendorPayout::CANCELLED => 'gray',
                        default => 'warning',
                    }),

                TextColumn::make('ready_at')
                    ->label('Ready to pay')
                    ->dateTime()
                    ->timezone(config('store.timezone'))
                    ->placeholder('Not shipped'),

                TextColumn::make('stripe_transfer_id')
                    ->label('Transfer')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('failure_reason')
                    ->limit(60)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        VendorPayout::PENDING => 'Pending',
                        VendorPayout::TRANSFERRED => 'Transferred',
                        VendorPayout::FAILED => 'Failed',
                        VendorPayout::CANCELLED => 'Cancelled',
                    ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
