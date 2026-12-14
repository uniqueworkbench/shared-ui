{{-- A portal's Customers screen, laid out like the account app's Client Hub list: the owner's Customers from the account app, each
     in the portal, invited or neither ($customers: id, name, account_number, address?, locations_count?, contacts[name,email,phone,
     is_primary], portal_status customer|invited|null, organization_id, organization_name, since, invite{id,sent_to,expires_at};
     $page, $lastPage, $total, $search, $allowAll) --}}
@php
    $phone = fn (?string $value) => $value ? preg_replace('/^(\d{3})(\d{3})(\d{4})$/', '($1) $2-$3', $value) : null;
    // An older account app doesn't send these: the column is left out
    $hasLocations = isset($customers[0]['locations_count']);
@endphp
<x-workbench-layout :title="__('Customers')">
    <x-slot name="breadcrumb">
        <x-breadcrumbs :breadcrumbs="[['label' => __('Customers')]]" />
    </x-slot>

    <div class="space-y-6">
        @if (session('success'))<x-callout icon="fa-solid fa-check" :title="session('success')" />@endif
        @error('portal')<x-callout icon="fa-solid fa-triangle-exclamation" :title="$message" />@enderror

        <x-card :padded="false">
            <div class="px-6 py-4 border-b border-zinc-200">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <h2 class="text-lg font-medium text-zinc-900">{{ __('Customers') }}</h2>
                    <a href="{{ route('portal.customers.create') }}" class="inline-flex items-center px-3 py-2 rounded-md font-semibold text-sm whitespace-nowrap focus:outline-none focus:ring-2 focus:ring-bt_primary-500 focus:ring-offset-2 transition bg-bt_primary-600 text-white hover:bg-bt_primary-700">
                        <i class="fa-solid fa-plus me-2"></i>{{ __('New Customer') }}
                    </a>
                </div>
                <p class="mt-1 text-sm text-zinc-600">
                    @if ($allowAll)
                        {{ __('The same customers as in Unique Workbench. All of them can use this portal.') }}
                    @else
                        {{ __('The same customers as in Unique Workbench. Invite the ones who should use this portal — we email or text their contact a link.') }}
                    @endif
                    <a href="{{ route('portal.access') }}" class="text-bt_primary-600 hover:text-bt_primary-800">{{ __('Portal Access') }}</a>
                </p>
            </div>

            <form method="GET" action="{{ route('portal.customers') }}" class="px-6 py-4 border-b border-zinc-100 bg-zinc-50">
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-zinc-400 text-sm"></i>
                        <input type="search" name="q" value="{{ $search }}" autofocus aria-label="{{ __('Search customers') }}"
                               placeholder="{{ __('Search customers by name, account number, or a contact’s name or email…') }}"
                               class="w-full ps-9 text-sm border-zinc-300 rounded-md focus:border-bt_primary-500 focus:ring-bt_primary-500">
                    </div>
                    <button type="submit" class="px-4 py-2 bg-white border border-zinc-300 rounded-md text-sm text-zinc-700 hover:bg-zinc-50">{{ __('Search') }}</button>
                    @if ($search !== '')
                        <a href="{{ route('portal.customers') }}" class="inline-flex items-center px-4 py-2 bg-white border border-zinc-300 rounded-md text-sm text-zinc-700 hover:bg-zinc-50">
                            <i class="fa-solid fa-xmark me-1.5"></i>{{ __('Clear') }}
                        </a>
                    @endif
                </div>
            </form>

            @if (! count($customers))
                <p class="p-6 text-sm text-zinc-500">{{ $search !== '' ? __('No customers match.') : __('No customers yet.') }}</p>
            @else
                <x-data-table>
                    <x-slot name="head">
                        <x-data-table.th>{{ __('Name') }}</x-data-table.th>
                        <x-data-table.th>{{ __('Contact') }}</x-data-table.th>
                        <x-data-table.th hide="lg">{{ __('Workbench Organization') }}</x-data-table.th>
                        @if ($hasLocations)<x-data-table.th hide="xl" align="right">{{ __('Locations') }}</x-data-table.th>@endif
                        <x-data-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-data-table.th>
                    </x-slot>
                    @foreach ($customers as $customer)
                        @php
                            $status = $customer['portal_status'];
                            $contacts = collect($customer['contacts']);
                            $contact = $contacts->firstWhere('is_primary', true) ?? $contacts->first();
                        @endphp
                        <x-data-table.row data-customer="{{ $customer['id'] }}">
                            <x-data-table.td primary>
                                <a href="{{ route('portal.customers.edit', $customer['id']) }}" class="text-bt_primary-600 hover:text-bt_primary-800">{{ $customer['name'] }}</a>
                                @if ($status === 'customer')
                                    <span class="ms-1 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800" data-portal-pill><i class="fa-solid fa-handshake me-1"></i>{{ __('Portal') }}</span>
                                @elseif ($status === 'invited')
                                    <span class="ms-1 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-amber-100 text-amber-800" data-portal-pill><i class="fa-solid fa-handshake me-1"></i>{{ __('Invited') }}</span>
                                @endif
                                @if ($customer['account_number'])<div class="text-xs font-normal text-zinc-500">{{ $customer['account_number'] }}</div>@endif
                                @if ($customer['address'] ?? null)<div class="text-xs font-normal text-zinc-500">{{ $customer['address'] }}</div>@endif
                            </x-data-table.td>
                            <x-data-table.td label="{{ __('Contact') }}">
                                @if ($contact)
                                    <div class="font-medium text-zinc-800">{{ $contact['name'] }}</div>
                                    <div>{{ $contact['email'] }}</div>
                                    <div>{{ $phone($contact['phone']) }}</div>
                                @else
                                    <div class="text-xs text-zinc-500">{{ __('No contact with an email address or phone number.') }} <a href="{{ route('portal.customers.edit', $customer['id']) }}" class="text-bt_primary-600 hover:text-bt_primary-800">{{ __('Add one') }}</a></div>
                                @endif
                            </x-data-table.td>
                            <x-data-table.td hide="lg" label="{{ __('Workbench Organization') }}">
                                @if ($status === 'customer')
                                    <div>{{ $customer['organization_name'] }}</div>
                                    <div class="text-xs text-zinc-500">{{ __('Since :date', ['date' => $customer['since']]) }}</div>
                                @elseif ($status === 'invited')
                                    <div class="text-xs text-zinc-500">{{ __('Invited at :to — expires :date', ['to' => $customer['invite']['sent_to'], 'date' => $customer['invite']['expires_at']]) }}</div>
                                @endif
                            </x-data-table.td>
                            @if ($hasLocations)
                                <x-data-table.td hide="xl" label="{{ __('Locations') }}" align="right">{{ $customer['locations_count'] }}</x-data-table.td>
                            @endif
                            <x-data-table.td align="right">
                                <div class="flex flex-wrap items-center sm:justify-end gap-3">
                                @if ($status === 'customer')
                                    <form method="POST" action="{{ route('portal.customers.destroy', $customer['organization_id']) }}" data-confirm="{{ __('Remove :name from the portal? They stay in your Customers.', ['name' => $customer['name']]) }}" data-confirm-button="{{ __('Remove') }}">
                                        @csrf @method('DELETE')<button class="text-red-600 hover:text-red-800">{{ __('Remove from portal') }}</button>
                                    </form>
                                @elseif ($status === 'invited')
                                    <span class="flex items-center sm:justify-end gap-3">
                                        <form method="POST" action="{{ route('portal.invites.resend', $customer['invite']['id']) }}">@csrf<button class="text-bt_primary-600 hover:text-bt_primary-800">{{ __('Resend') }}</button></form>
                                        <form method="POST" action="{{ route('portal.invites.destroy', $customer['invite']['id']) }}">@csrf @method('DELETE')<button class="text-zinc-500 hover:text-zinc-800">{{ __('Withdraw') }}</button></form>
                                    </span>
                                @elseif ($contact)
                                    <form method="POST" action="{{ route('portal.invites.store') }}" class="flex flex-wrap items-center sm:justify-end gap-2">
                                        @csrf
                                        <input type="hidden" name="customer_id" value="{{ $customer['id'] }}">
                                        @php
                                            // Each contact's email (a link by email) and phone (a link by text) is a way to invite them
                                            $ways = $contacts->flatMap(fn ($c) => array_filter([
                                                $c['email'] ? ['via' => 'email:' . $c['email'], 'label' => $c['name'] . ' · ' . $c['email'] . ' (' . __('email') . ')'] : null,
                                                $c['phone'] ? ['via' => 'phone:' . $c['phone'], 'label' => $c['name'] . ' · ' . $phone($c['phone']) . ' (' . __('text') . ')'] : null,
                                            ]))->values();
                                        @endphp
                                        @if ($ways->count() > 1)
                                            <select name="via" class="max-w-[14rem] rounded-md border-zinc-300 text-sm py-1" aria-label="{{ __('Invite by') }}">
                                                @foreach ($ways as $way)<option value="{{ $way['via'] }}">{{ $way['label'] }}</option>@endforeach
                                            </select>
                                        @else
                                            <input type="hidden" name="via" value="{{ $ways->first()['via'] }}">
                                        @endif
                                        <x-outline-button type="submit">{{ __('Invite') }}</x-outline-button>
                                    </form>
                                @endif
                                    <form method="POST" action="{{ route('portal.customers.delete', $customer['id']) }}" data-delete-customer
                                          data-confirm="{{ __(':name, its locations and its portal access will be deleted from Unique Workbench and every app. Its contacts are kept, and nobody’s login is removed.', ['name' => $customer['name']]) }}"
                                          data-confirm-title="{{ __('Delete customer?') }}" data-confirm-button="{{ __('Delete') }}">
                                        @csrf @method('DELETE')
                                        <button class="text-zinc-400 hover:text-red-600" title="{{ __('Delete customer') }}" aria-label="{{ __('Delete :name', ['name' => $customer['name']]) }}"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </div>
                            </x-data-table.td>
                        </x-data-table.row>
                    @endforeach
                </x-data-table>

                @if ($lastPage > 1)
                    <div class="px-6 py-4 border-t border-zinc-200 flex items-center justify-between text-sm text-zinc-600">
                        <span>{{ __('Page :page of :last · :total customers', ['page' => $page, 'last' => $lastPage, 'total' => $total]) }}</span>
                        <span class="flex gap-4">
                            @if ($page > 1)<a class="text-bt_primary-600 hover:text-bt_primary-800" href="{{ route('portal.customers', array_filter(['q' => $search, 'page' => $page - 1])) }}">{{ __('Previous') }}</a>@endif
                            @if ($page < $lastPage)<a class="text-bt_primary-600 hover:text-bt_primary-800" href="{{ route('portal.customers', array_filter(['q' => $search, 'page' => $page + 1])) }}">{{ __('Next') }}</a>@endif
                        </span>
                    </div>
                @endif
            @endif
        </x-card>
    </div>
</x-workbench-layout>
