<?php

namespace App\Filament\Admin\Resources\Operasional\Schemas;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as DbSchema;

class OpsCashFlowForm
{
    public static function configure(Schema $schema): Schema
    {
        $user = Auth::user();
        $isPrivileged = $user && in_array($user->role, ['admin', 'headmaster'], true);
        $teacherId = static::resolveTeacherId($user);

        return $schema
            ->components([
                Section::make('Informasi Arus Kas')
                    ->description('Silakan isi detail transaksi kas di bawah ini.')
                    ->schema([
                        Hidden::make('user_id')
                            ->default(fn () => Auth::id())
                            ->dehydrateStateUsing(function ($state, ?object $record) use ($isPrivileged) {
                                if (! $isPrivileged) {
                                    return $record?->user_id ?? Auth::id();
                                }

                                return $state ?: ($record?->user_id ?? Auth::id());
                            }),

                        Hidden::make('teacher_id')
                            ->visible(fn () => DbSchema::hasColumn('ops_cash_flows', 'teacher_id'))
                            ->default(fn () => $teacherId)
                            ->dehydrateStateUsing(function ($state, ?object $record) use ($isPrivileged, $teacherId) {
                                if (! DbSchema::hasColumn('ops_cash_flows', 'teacher_id')) {
                                    return null;
                                }

                                if (! $isPrivileged) {
                                    return $record?->teacher_id ?? $teacherId;
                                }

                                return $state ?: ($record?->teacher_id ?? $teacherId);
                            }),

                        Select::make('academic_year_id')
                            ->label('Tahun Ajaran')
                            ->relationship('academicYear', 'year')
                            ->default(fn () => AcademicYear::where('is_active', true)->value('id'))
                            ->required()
                            ->searchable()
                            ->preload(),

                        Select::make('class_id')
                            ->label('Kelas (Opsional)')
                            ->options(function () use ($isPrivileged, $teacherId) {
                                $query = SchoolClass::query();

                                if (! $isPrivileged && $teacherId) {
                                    $schema = DbSchema::getColumnListing((new SchoolClass())->getTable());

                                    if (in_array('teacher_id', $schema, true)) {
                                        $query->where('teacher_id', $teacherId);
                                    } elseif (in_array('homeroom_teacher_id', $schema, true)) {
                                        $query->where('homeroom_teacher_id', $teacherId);
                                    }
                                }

                                return $query->pluck('name', 'id');
                            })
                            ->nullable()
                            ->searchable(),

                        DatePicker::make('date')
                            ->label('Tanggal Transaksi')
                            ->default(now())
                            ->required(),

                        Select::make('type')
                            ->label('Jenis Arus Kas')
                            ->options([
                                'in'  => 'Pemasukan (Masuk)',
                                'out' => 'Pengeluaran (Keluar)',
                            ])
                            ->default('in')
                            ->required(),

                        TextInput::make('amount')
                            ->label('Nominal (Rp)')
                            ->numeric()
                            ->prefix('Rp')
                            ->placeholder('0')
                            ->required()
                            ->columnSpanFull(),

                        Textarea::make('description')
                            ->label('Keterangan / Uraian')
                            ->nullable()
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }

    protected static function resolveTeacherId(?object $user): ?int
    {
        if (! $user) {
            return null;
        }

        if (method_exists($user, 'resolveTeacher')) {
            $teacher = $user->resolveTeacher();

            return $teacher?->id !== null ? (int) $teacher->id : null;
        }

        $teacherId = $user->teacher?->id ?? $user->teacherByUserId?->id ?? null;

        return $teacherId !== null ? (int) $teacherId : null;
    }

    public static function getSchema(): Schema
    {
        return static::configure(Schema::make());
    }
}