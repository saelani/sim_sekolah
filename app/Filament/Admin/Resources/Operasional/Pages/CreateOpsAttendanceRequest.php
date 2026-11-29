<?php

namespace App\Filament\Admin\Resources\Operasional\Pages;

use App\Filament\Admin\Resources\Operasional\OpsAttendanceRequestResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateOpsAttendanceRequest extends CreateRecord
{
    protected static string $resource = OpsAttendanceRequestResource::class;

    public function mount(): void
    {
        Notification::make()
            ->title('Form input tidak tersedia')
            ->body('Request absen hanya menampilkan data yang diajukan.')
            ->warning()
            ->send();

        $this->redirect(OpsAttendanceRequestResource::getUrl('index'), navigate: true);
    }
}