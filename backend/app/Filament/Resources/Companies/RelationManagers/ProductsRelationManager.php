<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Filament\Resources\Companies\CompanyResource;
use App\Media\ImageStore;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The company's products: the team can remove one (e.g. after a report); companies edit them in the app. */
class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->state(fn (Product $record) => $record->getTranslation('name', $record->sourceLocale())),
                TextColumn::make('sector')->formatStateUsing(fn (?string $state) => $state ? (CompanyResource::sectorOptions()[$state] ?? $state) : '—'),
                TextColumn::make('images_count')->counts('images')->label('Images'),
                TextColumn::make('created_at')->since(),
            ])
            ->recordActions([
                DeleteAction::make()->before(function (Product $record, ImageStore $images) {
                    foreach ($record->images as $image) {
                        $images->delete($image->path, 'product');
                    }
                }),
            ]);
    }
}
