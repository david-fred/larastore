<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domains\Catalog\Actions\StoreProduct;
use App\Filament\Resources\Products\ProductResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var StoreProduct $action */
        $action = app(StoreProduct::class);

        return $action->handle($data);
    }
}
