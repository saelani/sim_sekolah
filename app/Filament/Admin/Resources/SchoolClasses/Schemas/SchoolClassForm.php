<?php

namespace App\Filament\Admin\Resources\SchoolClasses\Schemas;

use Filament\Forms;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class SchoolClassForm
{
    public static function configure(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(50)
                    ->label('Nama Kelas'),

                Forms\Components\Select::make('academic_year_id')
                    ->relationship('academicYear', 'year')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->label('Tahun Ajaran'),

                Forms\Components\Select::make('teacher_id')
                    ->relationship(
                        name: 'teacher',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query): Builder => $query
                            ->where('is_active', true)
                            ->orderBy('name')
                    )
                    ->searchable()
                    ->preload()
                    ->nullable()
                    ->label('Wali Kelas / Guru'),

                Forms\Components\Select::make('level')
                    ->options([
                        '1' => 'Tingkat 1',
                        '2' => 'Tingkat 2',
                        '3' => 'Tingkat 3',
                        '4' => 'Tingkat 4',
                        '5' => 'Tingkat 5',
                        '6' => 'Tingkat 6',
                    ])
                    ->live()
                    ->afterStateHydrated(function ($state, Set $set): void {
                        if (blank($state)) {
                            return;
                        }

                        $set('phase', static::resolvePhaseFromLevel((int) $state));
                    })
                    ->afterStateUpdated(function ($state, Set $set): void {
                        if (blank($state)) {
                            $set('phase', null);
                            return;
                        }

                        $set('phase', static::resolvePhaseFromLevel((int) $state));
                    })
                    ->required()
                    ->label('Tingkat'),

                Forms\Components\Select::make('phase')
                    ->options([
                        'A' => 'Fase A (Tingkat 1–2)',
                        'B' => 'Fase B (Tingkat 3–4)',
                        'C' => 'Fase C (Tingkat 5–6)',
                    ])
                    ->disabled()
                    ->dehydrated()
                    ->required()
                    ->label('Fase (Otomatis)'),
            ]);
    }

    protected static function resolvePhaseFromLevel(int $level): ?string
    {
        return match ($level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => null,
        };
    }
}