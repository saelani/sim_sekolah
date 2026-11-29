<?php

namespace App\Filament\Admin\Resources\Akademik\Tables;

use App\Models\Teacher;
use App\Models\TeacherSubjectClass;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ReportCardTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $user = Auth::user();

                if (! $user) {
                    return $query->whereRaw('1 = 0');
                }

                $query->with(['enrollment.student', 'enrollment.schoolClass', 'enrollment.academicYear']);

                if (in_array($user->role ?? null, ['admin', 'headmaster'], true)) {
                    return $query;
                }

                $teacherId = Teacher::query()
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->value('id');

                if (! $teacherId) {
                    return $query->whereRaw('1 = 0');
                }

                $taughtClassIds = TeacherSubjectClass::query()
                    ->where('teacher_id', $teacherId)
                    ->pluck('class_id')
                    ->filter()
                    ->unique()
                    ->values();

                return $query->whereHas('enrollment.schoolClass', function (Builder $classQuery) use ($teacherId, $taughtClassIds): void {
                    $classQuery->where(function (Builder $q) use ($teacherId, $taughtClassIds): void {
                        $q->where('teacher_id', $teacherId);

                        if ($taughtClassIds->isNotEmpty()) {
                            $q->orWhereIn('id', $taughtClassIds);
                        }
                    });
                });
            })
            ->columns([
                Tables\Columns\TextColumn::make('enrollment.student.name')
                    ->label('Siswa')
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query
                            ->leftJoin('acad_enrollments', 'grade_report_cards.enrollment_id', '=', 'acad_enrollments.id')
                            ->leftJoin('acad_students', 'acad_enrollments.student_id', '=', 'acad_students.id')
                            ->orderBy('acad_students.name', $direction)
                            ->select('grade_report_cards.*');
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('enrollment.student', function (Builder $q) use ($search): void {
                            $q->where('name', 'like', "%{$search}%")
                                ->orWhere('nis', 'like', "%{$search}%")
                                ->orWhere('nisn', 'like', "%{$search}%");
                        });
                    }),

                Tables\Columns\TextColumn::make('enrollment.schoolClass.name')
                    ->label('Kelas')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('phase')
                    ->label('Fase')
                    ->state(fn ($record): ?string => static::resolvePhaseFromRecord($record))
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'A' => 'Fase A (Kls 1–2)',
                        'B' => 'Fase B (Kls 3–4)',
                        'C' => 'Fase C (Kls 5–6)',
                        default => '-',
                    })
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'A' => 'info',
                        'B' => 'warning',
                        'C' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('sick')
                    ->label('Sakit')
                    ->formatStateUsing(fn ($state): string => ((int) ($state ?? 0)) . ' hr')
                    ->badge()
                    ->color(fn ($state): string => (int) ($state ?? 0) > 0 ? 'danger' : 'success')
                    ->sortable(),

                Tables\Columns\TextColumn::make('permission')
                    ->label('Izin')
                    ->formatStateUsing(fn ($state): string => ((int) ($state ?? 0)) . ' hr')
                    ->badge()
                    ->color(fn ($state): string => (int) ($state ?? 0) > 0 ? 'warning' : 'success')
                    ->sortable(),

                Tables\Columns\TextColumn::make('unexcused')
                    ->label('Tanpa Izin')
                    ->formatStateUsing(fn ($state): string => ((int) ($state ?? 0)) . ' hr')
                    ->badge()
                    ->color(fn ($state): string => (int) ($state ?? 0) > 0 ? 'danger' : 'success')
                    ->sortable(),

                Tables\Columns\TextColumn::make('height_weight')
                    ->label('Tinggi & Berat')
                    ->placeholder('-')
                    ->searchable(),

                Tables\Columns\TextColumn::make('health_notes')
                    ->label('Catatan Kesehatan')
                    ->limit(50)
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('is_promoted')
                    ->label('Dilanjutkan')
                    ->formatStateUsing(fn ($state): string => match (true) {
                        is_null($state) => 'Belum Ditentukan',
                        (bool) $state => 'Ya',
                        default => 'Tidak',
                    })
                    ->badge()
                    ->color(fn ($state): string => match (true) {
                        is_null($state) => 'gray',
                        (bool) $state => 'success',
                        default => 'danger',
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('is_locked')
                    ->label('Dikunci')
                    ->formatStateUsing(fn ($state): string => (bool) $state ? 'Terkunci' : 'Terbuka')
                    ->badge()
                    ->color(fn ($state): string => (bool) $state ? 'warning' : 'gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('phase')
                    ->label('Fase')
                    ->options([
                        'A' => 'Fase A (Kelas 1–2)',
                        'B' => 'Fase B (Kelas 3–4)',
                        'C' => 'Fase C (Kelas 5–6)',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $phase = $data['value'] ?? null;

                        if (blank($phase)) {
                            return $query;
                        }

                        $phaseUpper = strtoupper((string) $phase);
                        $levels = match ($phaseUpper) {
                            'A' => [1, 2],
                            'B' => [3, 4],
                            'C' => [5, 6],
                            default => [],
                        };

                        return $query->whereHas('enrollment.schoolClass', function (Builder $classQuery) use ($phaseUpper, $levels): void {
                            if (! empty($levels)) {
                                $classQuery->where(function (Builder $q) use ($phaseUpper, $levels): void {
                                    $q->whereIn('level', $levels)
                                        ->orWhere('phase', $phaseUpper);
                                });
                            } else {
                                $classQuery->where('phase', $phaseUpper);
                            }
                        });
                    }),

                Tables\Filters\TernaryFilter::make('is_locked')
                    ->label('Status Kunci'),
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

    protected static function resolvePhaseFromRecord(mixed $record): ?string
    {
        $schoolClass = $record->enrollment?->schoolClass;

        if (! $schoolClass) {
            return null;
        }

        $level = (int) ($schoolClass->level ?? 0);

        return match ($level) {
            1, 2 => 'A',
            3, 4 => 'B',
            5, 6 => 'C',
            default => $schoolClass->phase ? strtoupper((string) $schoolClass->phase) : null,
        };
    }
}