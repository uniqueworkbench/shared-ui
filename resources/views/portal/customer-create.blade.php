{{-- A portal's New Customer form: added to the owner's Customers in the account app, and optionally invited --}}
<x-workbench-layout :title="__('New Customer')">
    <x-slot name="breadcrumb">
        <x-breadcrumbs :breadcrumbs="[['label' => __('Customers'), 'url' => route('portal.customers')], ['label' => __('New Customer')]]" />
    </x-slot>

    <div class="space-y-6">
        @error('new_customer')<x-callout icon="fa-solid fa-triangle-exclamation" :title="$message" />@enderror

        <x-card :title="__('New Customer')" :description="__('Adds them to your Customers in Unique Workbench, with their first contact. You can invite them to this portal right away.')">
            <form method="POST" action="{{ route('portal.customers.store') }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <div class="sm:col-span-2">
                    <x-input-label for="new-name" :value="__('Customer name')" />
                    <x-text-input id="new-name" name="name" type="text" class="block mt-1 w-full" :value="old('name')" required autofocus />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="new-first" :value="__('Contact first name')" />
                    <x-text-input id="new-first" name="first_name" type="text" class="block mt-1 w-full" :value="old('first_name')" required />
                    <x-input-error :messages="$errors->get('first_name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="new-last" :value="__('Contact last name')" />
                    <x-text-input id="new-last" name="last_name" type="text" class="block mt-1 w-full" :value="old('last_name')" />
                </div>
                <div>
                    <x-input-label for="new-email" :value="__('Contact email')" />
                    <x-text-input id="new-email" name="email" type="email" class="block mt-1 w-full" :value="old('email')" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="new-phone" :value="__('Contact phone (optional)')" />
                    <x-text-input id="new-phone" name="phone" type="text" class="block mt-1 w-full" :value="old('phone')" />
                </div>
                <label class="sm:col-span-2 flex items-center gap-2 text-sm text-zinc-700">
                    <input type="checkbox" name="invite" value="1" class="rounded border-zinc-300 text-bt_primary-600 focus:ring-bt_primary-500" @checked(old('invite', true))>
                    {{ __('Invite them to this portal now (by email, or by text if only a phone is given)') }}
                </label>
                <div class="sm:col-span-2 flex items-center gap-4">
                    <x-primary-button>{{ __('Add customer') }}</x-primary-button>
                    <a data-back href="{{ route('portal.customers') }}" class="text-sm text-zinc-600 hover:text-zinc-900">{{ __('Cancel') }}</a>
                </div>
            </form>
        </x-card>
    </div>
</x-workbench-layout>
