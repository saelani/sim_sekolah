<?php

namespace App\Filament\Admin\Resources\GalleryItems\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class GalleryItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('gallery_id')
                    ->relationship('gallery', 'title')
                    ->required()
                    ->label('Galeri Induk'),

                Select::make('type')
                    ->options([
                        'image' => 'Gambar',
                        'video_url' => 'URL Video',
                    ])
                    ->default('image')
                    ->live()
                    ->required()
                    ->label('Tipe Item'),

                FileUpload::make('file_or_url')
                    ->label('Upload Gambar')
                    ->image()
                    ->disk('public')
                    ->directory('galleries')
                    ->imageEditor()
                    ->maxSize(5120)
                    ->visible(fn (Get $get): bool => $get('type') === 'image')
                    ->required(fn (Get $get): bool => $get('type') === 'image'),

                TextInput::make('file_or_url')
                    ->label('URL Video')
                    ->placeholder('https://www.youtube.com/watch?v=...')
                    ->maxLength(255)
                    ->visible(fn (Get $get): bool => $get('type') === 'video_url')
                    ->required(fn (Get $get): bool => $get('type') === 'video_url'),

                TextInput::make('caption')
                    ->maxLength(255)
                    ->label('Caption'),
            ]);
    }
}