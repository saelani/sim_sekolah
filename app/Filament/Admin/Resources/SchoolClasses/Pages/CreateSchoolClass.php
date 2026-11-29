<?php

namespace App\Filament\Admin\Resources\SchoolClasses\Pages;

use App\Filament\Admin\Resources\SchoolClasses\SchoolClassResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Notifications\Notification;


class CreateSchoolClass extends CreateRecord
{
    protected static string $resource = SchoolClassResource::class;

    public function mount(): void
    {
        Notification::make()
            ->title('Form input tidak tersedia')
            ->body('Request absen hanya menampilkan data yang diajukan.')
            ->warning()
            ->send();

        $this->redirect(SchoolClassResource::getUrl('index'), navigate: true);
    }
}
