<?php

namespace App\Filament\Admin\Resources\TeacherSubjectClasses\Schemas;

use App\Models\AcademicYear;
use App\Models\Teacher;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class TeacherSubjectClassForm
{
    public static function configure(Schema $form): Schema
    {
        $user = Auth::user();
        $isPrivileged = static::isAdminOrHeadmaster($user);
        $defaultTeacherId = static::resolveTeacherId($user);
        $activeAcademicYearId = AcademicYear::query()->where('is_active', true)->value('id');

        return $form
            ->schema([
                Section::make('Pembagian Guru Mapel & Kelas')
                    ->description('Atur penugasan guru pada mata pelajaran, kelas, dan tahun ajaran.')
                    ->columns([
                        'default' => 1,
                        'sm'      => 2,
                    ])
                    ->schema([
                        Hidden::make('teacher_id')
                            ->visible(fn () => ! $isPrivileged)
                            ->default($defaultTeacherId)
                            ->dehydrateStateUsing(function ($state, ?object $record) use ($isPrivileged, $defaultTeacherId) {
                                if ($isPrivileged) {
                                    return $state ?: $record?->teacher_id;
                                }

                                return $record?->teacher_id ?? $defaultTeacherId ?? $state;
                            }),

                        Select::make('teacher_id')
                            ->label('Guru')
                            ->relationship('teacher', 'name')
                            ->default($defaultTeacherId)
                            ->visible(fn () => $isPrivileged)
                            ->required()
                            ->searchable()
                            ->preload(),

                        Select::make('subject_id')
                            ->label('Mapel')
                            ->relationship('subject', 'name')
                            ->required()
                            ->searchable()
                            ->preload(),

                        Select::make('class_id')
                            ->label('Kelas')
                            ->relationship('schoolClass', 'name')
                            ->required()
                            ->searchable()
                            ->preload(),

                        Select::make('academic_year_id')
                            ->label('Tahun Ajaran')
                            ->relationship('academicYear', 'year')
                            ->default($activeAcademicYearId)
                            ->required()
                            ->searchable()
                            ->preload(),
                    ]),
            ]);
    }

    protected static function isAdminOrHeadmaster(?object $user): bool
    {
        if (! $user) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? $user->role_type ?? $user->type ?? '')));

        return in_array($role, ['admin', 'administrator', 'super_admin', 'headmaster', 'kepala_sekolah', 'kepsek'], true)
            || (bool) ($user->is_admin ?? false);
    }

    protected static function resolveTeacherId(?object $user): ?int
    {
        if (! $user) {
            return null;
        }

        if (! empty($user->teacher_id)) {
            return (int) $user->teacher_id;
        }

        if (method_exists($user, 'resolveTeacher')) {
            $teacher = $user->resolveTeacher();
            if ($teacher?->id !== null) {
                return (int) $teacher->id;
            }
        }

        $teacherId = $user->teacher?->id ?? $user->teacherByUserId?->id ?? null;
        if ($teacherId !== null) {
            return (int) $teacherId;
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        if ($teacher) {
            return (int) $teacher->id;
        }

        if (DbSchema::hasTable('acad_teachers')) {
            $acadTeacherId = DB::table('acad_teachers')->where('user_id', $user->id)->value('id');
            if ($acadTeacherId) {
                return (int) $acadTeacherId;
            }
        }

        return null;
    }

    public static function getSchema(): Schema
    {
        return static::configure(Schema::make());
    }
}