<?php

namespace App\Filament\Admin\Resources\ExamSession;

use App\Filament\Admin\Resources\ExamSession\Pages\CreateExamSession;
use App\Filament\Admin\Resources\ExamSession\Pages\EditExamSession;
use App\Filament\Admin\Resources\ExamSession\Pages\ListExamSessions;
use App\Filament\Admin\Resources\ExamSession\Schemas\ExamSessionForm;
use App\Filament\Admin\Resources\ExamSession\Tables\ExamSessionTable;
use App\Models\ExamSession;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ExamSessionResource extends Resource
{
    protected static ?string $model = ExamSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::ClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Hasil & Sesi Ujian';

    protected static ?string $modelLabel = 'Sesi Ujian';

    protected static ?string $pluralModelLabel = 'Daftar Sesi Ujian';

    public static function getNavigationGroup(): ?string
    {
        return 'Manajemen CBT & Nilai';
    }

    public static function form(Schema $schema): Schema
    {
        return ExamSessionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ExamSessionTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListExamSessions::route('/'),
            'create' => CreateExamSession::route('/create'),
            'edit'   => EditExamSession::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (in_array($user->role, ['admin', 'headmaster'], true)) {
            return $query;
        }

        if ($user->role === 'teacher') {
            $teacherId = static::resolveTeacherId($user);

            if (! $teacherId) {
                return $query->whereRaw('1 = 0');
            }

            $model = $query->getModel();

            // Jika tabel exam_sessions memiliki kolom teacher_id langsung
            if ($model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'teacher_id')) {
                return $query->where($model->qualifyColumn('teacher_id'), $teacherId);
            }

            // Jika kepemilikan sesi ujian mengikuti teacher_id pada relasi exam
            if (method_exists($model, 'exam')) {
                return $query->whereHas('exam', function (Builder $q) use ($teacherId) {
                    $q->where($q->getModel()->qualifyColumn('teacher_id'), $teacherId);
                });
            }

            return $query->whereRaw('1 = 0');
        }

        return $query->whereRaw('1 = 0');
    }

    public static function canViewAny(): bool
    {
        $user = Auth::user();

        return (bool) $user && in_array($user->role, ['admin', 'headmaster', 'teacher'], true);
    }

    public static function canCreate(): bool
    {
        $user = Auth::user();

        return (bool) $user && in_array($user->role, ['admin', 'headmaster', 'teacher'], true);
    }

    public static function canView(Model $record): bool
    {
        return static::ownsRecordOrPrivileged($record);
    }

    public static function canEdit(Model $record): bool
    {
        return static::ownsRecordOrPrivileged($record);
    }

    public static function canDelete(Model $record): bool
    {
        return static::ownsRecordOrPrivileged($record);
    }

    protected static function ownsRecordOrPrivileged(Model $record): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        if (in_array($user->role, ['admin', 'headmaster'], true)) {
            return true;
        }

        if ($user->role === 'teacher') {
            $teacherId = static::resolveTeacherId($user);

            if (! $teacherId) {
                return false;
            }

            if ($record->getConnection()->getSchemaBuilder()->hasColumn($record->getTable(), 'teacher_id')) {
                return (int) $record->getAttribute('teacher_id') === $teacherId;
            }

            if (method_exists($record, 'exam') && $record->exam) {
                return (int) $record->exam->getAttribute('teacher_id') === $teacherId;
            }
        }

        return false;
    }

    protected static function resolveTeacherId(object $user): ?int
    {
        if (method_exists($user, 'resolveTeacher')) {
            $teacher = $user->resolveTeacher();

            return $teacher?->id !== null ? (int) $teacher->id : null;
        }

        $teacherId = $user->teacher?->id ?? $user->teacherByUserId?->id ?? null;

        return $teacherId !== null ? (int) $teacherId : null;
    }

    public static function getRelations(): array
    {
        return [];
    }
}