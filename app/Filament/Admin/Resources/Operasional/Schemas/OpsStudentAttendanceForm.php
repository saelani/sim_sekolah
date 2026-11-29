<?php

namespace App\Filament\Admin\Resources\Operasional\Schemas;

use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class OpsStudentAttendanceForm
{
    public static function configure(Schema $schema): Schema
    {
        $user = Auth::user();
        $isPrivileged = static::isPrivilegedUser($user);
        $teacher = static::resolveTeacher($user);
        $defaultTeacherId = $teacher?->id ? (int) $teacher->id : null;
        $allowedClassIds = static::getAllowedClassIds($defaultTeacherId);
        $defaultClassId = ! empty($allowedClassIds) ? (int) $allowedClassIds[0] : null;

        return $schema
            ->components([
                Section::make('Detail Absen')
                    ->description('Silakan isi data kehadiran siswa di bawah ini.')
                    ->columns([
                        'default' => 1,
                        'sm'      => 2,
                    ])
                    ->schema([
                        Hidden::make('user_id')
                            ->default(fn () => Auth::id())
                            ->dehydrateStateUsing(fn ($state, ?object $record) => $record?->user_id ?? ($state ?: Auth::id())),

                        Hidden::make('teacher_id')
                            ->visible(fn () => ! $isPrivileged)
                            ->default($defaultTeacherId)
                            ->dehydrateStateUsing(fn ($state, ?object $record) => $record?->teacher_id ?? $defaultTeacherId ?? $state),

                        Select::make('teacher_id')
                            ->label('Guru Penginput')
                            ->options(fn () => Teacher::query()->orderBy('name')->pluck('name', 'id'))
                            ->default($defaultTeacherId)
                            ->visible(fn () => $isPrivileged)
                            ->searchable()
                            ->preload(),

                        Hidden::make('class_id')
                            ->visible(fn () => ! $isPrivileged)
                            ->default($defaultClassId)
                            ->dehydrateStateUsing(function ($state, callable $get, ?object $record) use ($defaultClassId) {
                                if ($state) {
                                    return $state;
                                }

                                $studentId = $get('student_id');
                                if ($studentId) {
                                    $studentClassId = Student::whereKey($studentId)->value('class_id');
                                    if ($studentClassId) {
                                        return (int) $studentClassId;
                                    }
                                }

                                return $record?->class_id ?? $defaultClassId;
                            }),

                        Select::make('class_id')
                            ->label('Kelas')
                            ->options(function () use ($isPrivileged, $allowedClassIds) {
                                $query = SchoolClass::query()->orderBy('name');

                                if (! $isPrivileged) {
                                    if (empty($allowedClassIds)) {
                                        return [];
                                    }
                                    $query->whereIn('id', $allowedClassIds);
                                }

                                return $query->pluck('name', 'id');
                            })
                            ->default($defaultClassId)
                            ->visible(fn () => $isPrivileged || count($allowedClassIds) > 1)
                            ->live()
                            ->afterStateUpdated(fn (callable $set) => $set('student_id', null))
                            ->searchable()
                            ->preload(),

                        Select::make('student_id')
                            ->label('Nama Siswa')
                            ->relationship(
                                name: 'student',
                                titleAttribute: 'name',
                                modifyQueryUsing: function (Builder $query, callable $get) use ($isPrivileged, $allowedClassIds) {
                                    $selectedClassId = $get('class_id');

                                    if ($selectedClassId) {
                                        $query->where('class_id', $selectedClassId);
                                        return;
                                    }

                                    if (! $isPrivileged) {
                                        if (empty($allowedClassIds)) {
                                            $query->whereRaw('1 = 0');
                                            return;
                                        }
                                        $query->whereIn('class_id', $allowedClassIds);
                                    }
                                }
                            )
                            ->required()
                            ->searchable()
                            ->preload(),

                        Select::make('status')
                            ->label('Status Kehadiran')
                            ->options([
                                'Hadir' => 'Hadir',
                                'Sakit' => 'Sakit',
                                'Izin'  => 'Izin',
                                'Alpa'  => 'Alpa',
                            ])
                            ->required()
                            ->default('Hadir'),

                        DatePicker::make('date')
                            ->label('Tanggal')
                            ->default(now())
                            ->required(),

                        Textarea::make('notes')
                            ->label('Catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    protected static function isPrivilegedUser(?object $user): bool
    {
        if (! $user) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? $user->role_type ?? $user->type ?? '')));

        return in_array($role, ['admin', 'administrator', 'super_admin', 'headmaster', 'kepala_sekolah', 'kepsek'], true)
            || (bool) ($user->is_admin ?? false);
    }

    protected static function resolveTeacher(?object $user): ?Teacher
    {
        if (! $user) {
            return null;
        }

        if (! empty($user->teacher_id)) {
            $teacher = Teacher::find($user->teacher_id);
            if ($teacher) {
                return $teacher;
            }
        }

        if (method_exists($user, 'resolveTeacher')) {
            $resolved = $user->resolveTeacher();
            if ($resolved instanceof Teacher) {
                return $resolved;
            }
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        if ($teacher) {
            return $teacher;
        }

        if (DbSchema::hasTable('acad_teachers')) {
            $teacherId = DB::table('acad_teachers')->where('user_id', $user->id)->value('id');
            if ($teacherId) {
                return Teacher::find($teacherId);
            }
        }

        return null;
    }

    protected static function getAllowedClassIds(?int $teacherId): array
    {
        if (! $teacherId) {
            return [];
        }

        $ids = collect();

        $schoolClassTable = (new SchoolClass())->getTable();
        if (DbSchema::hasTable($schoolClassTable)) {
            $columns = DbSchema::getColumnListing($schoolClassTable);
            foreach (['teacher_id', 'homeroom_teacher_id', 'wali_kelas_id', 'guru_id'] as $col) {
                if (in_array($col, $columns, true)) {
                    $ids = $ids->merge(SchoolClass::where($col, $teacherId)->pluck('id'));
                }
            }
        }

        if (DbSchema::hasTable('acad_classes')) {
            $columns = DbSchema::getColumnListing('acad_classes');
            foreach (['teacher_id', 'homeroom_teacher_id', 'wali_kelas_id', 'guru_id'] as $col) {
                if (in_array($col, $columns, true)) {
                    $ids = $ids->merge(DB::table('acad_classes')->where($col, $teacherId)->pluck('id'));
                }
            }
        }

        if (DbSchema::hasTable('acad_teacher_subject_classes')) {
            $ids = $ids->merge(
                DB::table('acad_teacher_subject_classes')
                    ->where('teacher_id', $teacherId)
                    ->pluck('class_id')
            );
        }

        return $ids->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function getSchema(): Schema
    {
        return static::configure(Schema::make());
    }
}