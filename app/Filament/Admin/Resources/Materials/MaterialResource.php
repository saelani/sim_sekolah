<?php

namespace App\Filament\Admin\Resources\Materials;

use App\Filament\Admin\Resources\Materials\Pages\CreateMaterial;
use App\Filament\Admin\Resources\Materials\Pages\EditMaterial;
use App\Filament\Admin\Resources\Materials\Pages\ListMaterials;
use App\Filament\Admin\Resources\Materials\Schemas\MaterialForm;
use App\Filament\Admin\Resources\Materials\Tables\MaterialsTable;
use App\Models\Material;
use App\Models\Teacher;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;

class MaterialResource extends Resource
{
    protected static ?string $model = Material::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::DocumentText;

    // 1. Mengubah Label Menu di Sidebar (Sub menu)
    protected static ?string $navigationLabel = 'Materi Belajar';

    // Mengubah judul/label halaman secara keseluruhan (breadcrumb, title page, dll)
    protected static ?string $modelLabel = 'Materi Belajar';
    protected static ?string $pluralModelLabel = 'Materi Belajar';

    protected static ?int $navigationSort = 7;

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

        $byUserId = Teacher::where('user_id', $user->id)->value('id')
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
            $teacherRole = strtolower((string) (Teacher::whereKey($teacherId)->value('role_type') ?? ''));
            if (in_array($teacherRole, ['admin', 'headmaster', 'super_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Membatasi data materi belajar berdasarkan user/guru yang login.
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

        $materialModel = new Material();
        $materialTable = $materialModel->getTable();
        $hasUserCol    = DbSchema::hasColumn($materialTable, 'user_id');
        $hasTeacherCol = DbSchema::hasColumn($materialTable, 'teacher_id');

        return $query->where(function (Builder $q) use ($user, $teacherId, $materialModel, $hasUserCol, $hasTeacherCol) {
            $matched = false;

            if ($hasUserCol) {
                $q->where('user_id', $user->id);
                $matched = true;
            }

            if ($teacherId) {
                if ($hasTeacherCol) {
                    $q->{$matched ? 'orWhere' : 'where'}('teacher_id', $teacherId);
                    $matched = true;
                }

                if (method_exists($materialModel, 'schoolClass')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('schoolClass', function (Builder $classQuery) use ($teacherId) {
                        $classTable = $classQuery->getModel()->getTable();
                        $hasClassTeacherCol  = DbSchema::hasColumn($classTable, 'teacher_id');
                        $hasClassHomeroomCol = DbSchema::hasColumn($classTable, 'homeroom_teacher_id');

                        $classQuery->where(function (Builder $cq) use ($teacherId, $hasClassTeacherCol, $hasClassHomeroomCol) {
                            $innerMatched = false;

                            if ($hasClassTeacherCol) {
                                $cq->where('teacher_id', $teacherId);
                                $innerMatched = true;
                            }

                            if ($hasClassHomeroomCol) {
                                $cq->{$innerMatched ? 'orWhere' : 'where'}('homeroom_teacher_id', $teacherId);
                                $innerMatched = true;
                            }

                            if (! $innerMatched) {
                                $cq->whereRaw('1 = 0');
                            }
                        });
                    });
                    $matched = true;
                }

                if (method_exists($materialModel, 'subject')) {
                    $q->{$matched ? 'orWhereHas' : 'whereHas'}('subject', function (Builder $subjectQuery) use ($teacherId) {
                        $subjectTable = $subjectQuery->getModel()->getTable();
                        if (DbSchema::hasColumn($subjectTable, 'teacher_id')) {
                            $subjectQuery->where('teacher_id', $teacherId);
                        } else {
                            $subjectQuery->whereRaw('1 = 0');
                        }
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
        return MaterialForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MaterialsTable::configure($table);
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
            'index'  => ListMaterials::route('/'),
            'create' => CreateMaterial::route('/create'),
            'edit'   => EditMaterial::route('/{record}/edit'),
        ];
    }
}