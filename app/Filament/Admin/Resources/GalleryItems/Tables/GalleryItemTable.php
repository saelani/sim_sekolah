<?php

namespace App\Filament\Admin\Resources\GalleryItems\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GalleryItemTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('gallery.title')
                    ->label('Galeri')
                    ->sortable()
                    ->searchable(),

                SelectColumn::make('type')
                    ->label('Tipe')
                    ->options([
                        'image' => 'Gambar',
                        'video_url' => 'URL Video',
                    ])
                    ->sortable()
                    ->searchable(),

                ImageColumn::make('file_or_url')
                    ->label('Preview Gambar')
                    ->disk('public')
                    ->square()
                    ->imageHeight(48)
                    ->visible(fn ($record): bool => $record?->type === 'image'),

                TextColumn::make('file_or_url')
                    ->label('URL Video')
                    ->limit(40)
                    ->copyable()
                    ->searchable()
                    ->visible(fn ($record): bool => $record?->type === 'video_url'),

                TextColumn::make('caption')
                    ->label('Caption')
                    ->limit(40)
                    ->searchable(),

                TextColumn::make('creator.name')
                    ->label('Dibuat Oleh')
                    ->sortable()
                    ->searchable()
                    ->placeholder('-'),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}