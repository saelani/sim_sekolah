<?php

namespace App\Filament\Admin\Resources\Posts\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class PostForm
{
    public static function configure(Schema $form): Schema
    {
        return $form
            ->schema([
                Select::make('category_id')
                    ->relationship('postCategory', 'name')
                    ->required()
                    ->label('Kategori Berita'),

                Hidden::make('user_id')
                    ->default(fn () => Auth::id())
                    ->required(),

                Grid::make(2)
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state ?? '')))
                            ->label('Judul'),

                        TextInput::make('slug')
                            ->required()
                            ->maxLength(255)
                            ->label('Slug'),
                    ]),

                Textarea::make('excerpt')
                    ->required()
                    ->maxLength(500)
                    ->rows(2)
                    ->label('Ekstrak / Pengantar'),

                Textarea::make('content')
                    ->required()
                    ->rows(12)
                    ->label('Isi Berita'),

                Grid::make(2)
                    ->schema([
                        FileUpload::make('thumbnail_path')
                            ->label('Upload Thumbnail')
                            ->image()
                            ->disk('public')
                            ->directory('posts')
                            ->imageEditor()
                            ->maxSize(5120),

                        Toggle::make('is_published')
                            ->label('Publikasi')
                            ->default(true),
                    ]),

                DatePicker::make('published_at')
                    ->label('Waktu Terbit')
                    ->displayFormat('Y-m-d H:i'),
            ]);
    }
}