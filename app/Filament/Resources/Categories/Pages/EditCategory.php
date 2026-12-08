<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Domains\Catalog\Actions\UpdateCategory;
use App\Domains\Catalog\Models\Category;
use App\Filament\Resources\Categories\CategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof Category);

        /** @var UpdateCategory $action */
        $action = app(UpdateCategory::class);

        return $action->handle($record, $data);
    }
}
