{{-- A portal's Edit Customer form: the customer's name and primary contact, saved in the account app ($customer: id, name,
     contact{first_name,last_name,email,phone}|null, contact_locked — the contact signs in to the owner's organization) --}}
@php
    $contact = $customer['contact'] ?? [];
    $locked = (bool) ($customer['contact_locked'] ?? false);
    $fields = [
        ['first_name', __('Contact first name'), 'text'],
        ['last_name', __('Contact last name'), 'text'],
        ['email', __('Contact email'), 'email'],
        ['phone', __('Contact phone'), 'text'],
    ];
@endphp
<x-workbench-layout :title="__('Edit Customer')">
    <x-slot name="breadcrumb">
        <x-breadcrumbs :breadcrumbs="[['label' => __('Customers'), 'url' => route('portal.customers')], ['label' => $customer['name']]]" />
    </x-slot>

    <div class="space-y-6">
        @if (session('success'))<x-callout icon="fa-solid fa-check" :title="session('success')" />@endif
        @error('portal')<x-callout icon="fa-solid fa-triangle-exclamation" :title="$message" />@enderror

        <x-card :title="__('Edit Customer')" :description="__('Changes are to your Customers in Unique Workbench, so every app sees them.')">
            <form method="POST" action="{{ route('portal.customers.update', $customer['id']) }}" class="grid gap-3 sm:grid-cols-2" data-dirty-form>
                @csrf @method('PUT')
                <div class="sm:col-span-2">
                    <x-input-label for="customer-name" :value="__('Customer name')" />
                    <x-text-input id="customer-name" name="name" type="text" class="block mt-1 w-full" :value="old('name', $customer['name'])" required />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>

                @if ($locked)
                    <div class="sm:col-span-2 text-sm text-zinc-600" data-contact-locked>
                        <div class="font-medium text-zinc-800">{{ trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? '')) }}</div>
                        <div>{{ $contact['email'] ?? '' }}</div>
                        <div>{{ $contact['phone'] ?? '' }}</div>
                        <p class="mt-1 text-xs text-zinc-500">{{ __('This person signs in to your organization, so edit their details in Unique Workbench.') }}</p>
                    </div>
                @else
                    @foreach ($fields as [$field, $label, $type])
                        <div>
                            <x-input-label for="contact-{{ $field }}" :value="$label" />
                            <x-text-input id="contact-{{ $field }}" :name="$field" :type="$type" class="block mt-1 w-full" :value="old($field, $contact[$field] ?? '')" />
                            <x-input-error :messages="$errors->get($field)" class="mt-2" />
                        </div>
                    @endforeach
                @endif

                <div class="sm:col-span-2 flex items-center gap-4">
                    <x-primary-button>{{ __('Save') }}</x-primary-button>
                    <button type="button" data-dirty-cancel data-href="{{ route('portal.customers') }}" class="text-sm text-zinc-600 hover:text-zinc-900">{{ __('Cancel') }}</button>
                </div>
            </form>
        </x-card>

        <x-card>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <p class="text-sm text-zinc-600">{{ __('Deleting removes :name, its locations and its portal access from every app. Its contacts are kept, and nobody’s login is removed.', ['name' => $customer['name']]) }}</p>
                <form method="POST" action="{{ route('portal.customers.delete', $customer['id']) }}"
                      data-confirm="{{ __(':name, its locations and its portal access will be deleted from Unique Workbench and every app. Its contacts are kept, and nobody’s login is removed.', ['name' => $customer['name']]) }}"
                      data-confirm-title="{{ __('Delete customer?') }}" data-confirm-button="{{ __('Delete') }}">
                    @csrf @method('DELETE')
                    <x-danger-button>{{ __('Delete customer') }}</x-danger-button>
                </form>
            </div>
        </x-card>
    </div>
</x-workbench-layout>
