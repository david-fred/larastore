<?php

namespace App\Filament\Vendor\Resources\Products\Pages;

use App\Domains\Catalog\Actions\UpdateProduct;
use App\Domains\Catalog\Models\Product;
use App\Domains\Catalog\Support\ProductFormData;
use App\Filament\Vendor\Resources\Products\ProductResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ProductFormData::fill($this->record, $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof Product);

        return app(UpdateProduct::class)->handle($record, $data);
    }
}
