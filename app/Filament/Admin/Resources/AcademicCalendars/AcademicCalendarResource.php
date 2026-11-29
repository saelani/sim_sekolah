<?php

namespace App\Filament\Admin\Resources\AcademicCalendars;

use App\Filament\Admin\Resources\AcademicCalendars\Pages\CreateAcademicCalendar;
use App\Filament\Admin\Resources\AcademicCalendars\Pages\EditAcademicCalendar;
use App\Filament\Admin\Resources\AcademicCalendars\Pages\GenerateAcademicCalendar;
use App\Filament\Admin\Resources\AcademicCalendars\Pages\ListAcademicCalendars;
use App\Filament\Admin\Resources\AcademicCalendars\Schemas\AcademicCalendarForm;
use App\Filament\Admin\Resources\AcademicCalendars\Tables\AcademicCalendarsTable;
use App\Models\AcademicCalendar;
use App\Models\Teacher;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class AcademicCalendarResource extends Resource
{
    protected static ?string $model = AcademicCalendar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::CalendarDays;

    protected static ?string $navigationLabel = 'Kalender Akademik';

    protected static ?string $modelLabel = 'Kalender Akademik';

    protected static ?string $pluralModelLabel = 'Kalender Akademik';

    protected static ?int $navigationSort = 6;

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    protected static function resolveTeacherId($user): ?int
    {
        if (! $user) {
            return null;
        }

        if (method_exists($user, 'resolveTeacher')) {
            $resolved = $user->resolveTeacher();
            if ($resolved?->id) {
                return (int) $resolved->id;
            }
        }

        if (! empty($user->teacher_id)) {
            return (int) $user->teacher_id;
        }

        $byUserId = Teacher::query()->where('user_id', $user->id)->value('id')
            ?? DB::table('acad_teachers')->where('user_id', $user->id)->value('id');

        return $byUserId ? (int) $byUserId : null;
    }

    protected static function isAdminOrHeadmaster($user, ?int $teacherId = null): bool
    {
        if (! $user) {
            return false;
        }

        if ((bool) ($user->is_admin ?? false)) {
            return true;
        }

        $userRole = strtolower((string) ($user->role ?? $user->role_type ?? ''));
        if (in_array($userRole, ['admin', 'headmaster', 'super_admin'], true)) {
            return true;
        }

        if ($teacherId) {
            $teacherRole = strtolower((string) (Teacher::query()->whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Membatasi data kalender akademik berdasarkan user yang login.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        $teacherId = static::resolveTeacherId($user);

        if (static::isAdminOrHeadmaster($user, $teacherId)) {
            return $query;
        }

        $calModel = new AcademicCalendar();
        $calTable = $calModel->getTable();
        $hasCalTeacherCol = DbSchema::hasColumn($calTable, 'teacher_id');
        $hasCalUserCol = DbSchema::hasColumn($calTable, 'user_id');

        return $query->where(function (Builder $q) use ($user, $teacherId, $calModel, $hasCalTeacherCol, $hasCalUserCol): void {
            $matched = false;

            if ($hasCalUserCol) {
                $q->where('user_id', $user->id);
                $matched = true;
            }

            if ($teacherId) {
                if ($hasCalTeacherCol) {
                    $q->{$matched ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                    $matched = true;
                }

                if (method_exists($calModel, 'learningObjective')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('learningObjective', function (Builder $subQuery) use ($user, $teacherId): void {
                        $loModel = $subQuery->getModel();
                        $loTable = $loModel->getTable();
                        $hasLoTeacherCol = DbSchema::hasColumn($loTable, 'teacher_id');
                        $hasLoUserCol = DbSchema::hasColumn($loTable, 'user_id');

                        $subQuery->where(function (Builder $lq) use ($user, $teacherId, $loModel, $hasLoTeacherCol, $hasLoUserCol): void {
                            $loMatched = false;

                            if ($hasLoTeacherCol) {
                                $lq->where('teacher_id', $teacherId);
                                $loMatched = true;
                            }

                            if ($hasLoUserCol) {
                                $lq->{$loMatched ? 'orWhere' : 'where'}('user_id', $user->id);
                                $loMatched = true;
                            }

                            if (method_exists($loModel, 'sumativeScope')) {
                                $lq->{$loMatched ? 'orWhereHas' : 'whereHas'}('sumativeScope', function (Builder $scopeQuery) use ($user, $teacherId): void {
                                    $scopeTable = $scopeQuery->getModel()->getTable();
                                    $hasScopeTeacherCol = DbSchema::hasColumn($scopeTable, 'teacher_id');
                                    $hasScopeUserCol = DbSchema::hasColumn($scopeTable, 'user_id');

                                    $scopeQuery->where(function (Builder $sq) use ($user, $teacherId, $hasScopeTeacherCol, $hasScopeUserCol): void {
                                        $scopeMatched = false;

                                        if ($hasScopeTeacherCol) {
                                            $sq->where('teacher_id', $teacherId);
                                            $scopeMatched = true;
                                        }

                                        if ($hasScopeUserCol) {
                                            $sq->{$scopeMatched ? 'orWhere' : 'where'}('user_id', $user->id);
                                            $scopeMatched = true;
                                        }

                                        if (! $scopeMatched) {
                                            $sq->whereRaw('1 = 0');
                                        }
                                    });
                                });
                            } elseif (! $loMatched) {
                                $lq->whereRaw('1 = 0');
                            }
                        });
                    });
                    $matched = true;
                }
            }

            if (! $matched) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function form(Schema $schema): Schema
    {
        return AcademicCalendarForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AcademicCalendarsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAcademicCalendars::route('/'),
            'create' => CreateAcademicCalendar::route('/create'),
            'edit' => EditAcademicCalendar::route('/{record}/edit'),
            'generate' => GenerateAcademicCalendar::route('/generate'),
        ];
    }
}