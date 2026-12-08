<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Domains\Catalog\Actions\StoreCategory;
use App\Filament\Resources\Categories\CategoryResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    protected function handleRecordCreation(array $data): Model
    {

        /** @var StoreCategory $action */
        $action = app(StoreCategory::class);

        return $action->handle($data);
    }
}
