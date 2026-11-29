<?php

namespace App\Filament\Admin\Resources\Enrollments\Pages;

use App\Filament\Admin\Resources\Enrollments\EnrollmentResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Notifications\Notification;


class CreateEnrollment extends CreateRecord
{
    protected static string $resource = EnrollmentResource::class;

    public function mount(): void
    {
        Notification::make()
            ->title('Form input tidak tersedia')
            ->body('Request absen hanya menampilkan data yang diajukan.')
            ->warning()
            ->send();

        $this->redirect(EnrollmentResource::getUrl('index'), navigate: true);
    }
}
