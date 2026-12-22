<x-filament-panels::page>
    <form wire:submit="create" style="display: flex; flex-direction: column; gap: 1.5rem;">
        {{ $this->form }}

        <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
            <x-filament::button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="create, createAnother"
            >
                Simpan
            </x-filament::button>

            <x-filament::button
                type="button"
                color="gray"
                wire:click="createAnother"
                wire:loading.attr="disabled"
                wire:target="create, createAnother"
            >
                Simpan & Tambah Lainnya
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
