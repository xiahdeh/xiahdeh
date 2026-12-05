<div class="stack">
    <x-ui::section :title="__('Settings')" :subtitle="__('Manage the essentials of your account.')" group="settings" />

    <x-ui::card :title="__('Reports')" icon="document-chart-bar">
        <form method="post" wire:submit="save" class="stack" novalidate>
            <x-ui::field type="url" :label="__('Appointment page')" name="bookingUrl" wire:model="bookingUrl" :placeholder="'https://…'" inputmode="url"
                         :hint="__('The banner at the end of every report sends readers here. Leave empty to use the default page (meet.brevo.com/xiahdeh).')" />
            <div><x-ui::button icon="check" type="submit" target="save">{{ __('Save') }}</x-ui::button></div>
        </form>
    </x-ui::card>
</div>
