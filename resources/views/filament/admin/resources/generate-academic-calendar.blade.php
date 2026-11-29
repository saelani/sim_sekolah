<x-filament-panels::page>
    <form wire:submit="submit" class="space-y-6">
        {{ $this->form }}

        <div class="mt-4 flex items-center gap-3">
            <x-filament::button
                type="submit"
                color="success"
                icon="heroicon-o-sparkles"
            >
                Mulai Auto-Generate
            </x-filament::button>

            <x-filament::button
                type="button"
                color="gray"
                tag="a"
                :href="\App\Filament\Admin\Resources\AcademicCalendars\AcademicCalendarResource::getUrl('index')"
            >
                Batal
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>