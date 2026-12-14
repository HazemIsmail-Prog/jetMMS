<div>
    <x-slot name="header">
        <div class=" flex items-center justify-between">
            <h2 class="font-semibold text-xl flex gap-3 items-center text-gray-800 dark:text-gray-200 leading-tight">
                {{ __('messages.cash_disbursement') }}
            </h2>
            <span id="excel"></span>
        </div>
    </x-slot>

    @teleport('#excel')
        <div>
            <x-button wire:confirm="{{ __('messages.are_u_sure') }}"
                wire:loading.class=" animate-pulse duration-75 cursor-not-allowed" wire:click="excel"
                wire:loading.attr="disabled">
                <span class="hidden text-red-400 dark:text-red-600" wire:loading.remove.class=" hidden" wire:target="excel">
                    {{ __('messages.exporting') }}
                </span>
                <span wire:loading.remove wire:target="excel">{{ __('messages.export_to_excel') }}</span>
            </x-button>
        </div>
    @endteleport

    {{-- Filters --}}
    <div class=" grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-3 no-print">

        <div class=" col-span-1 md:col-span-2 xl:col-span-4">
            <x-label for="start_date">{{ __('messages.date') }}</x-label>
            <x-input type="date" class="w-full" id="start_date" wire:model.live="filters.start_date" />
            <x-input type="date" class="w-full" id="end_date" wire:model.live="filters.end_date" />
        </div>
    </div>

    <div class="hidden text-center p-20" wire:loading.class.remove="hidden" role="status">
        <svg aria-hidden="true" class="inline w-10 h-10 text-gray-200 animate-spin dark:text-gray-600 fill-blue-600" viewBox="0 0 100 101" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M100 50.5908C100 78.2051 77.6142 100.591 50 100.591C22.3858 100.591 0 78.2051 0 50.5908C0 22.9766 22.3858 0.59082 50 0.59082C77.6142 0.59082 100 22.9766 100 50.5908ZM9.08144 50.5908C9.08144 73.1895 27.4013 91.5094 50 91.5094C72.5987 91.5094 90.9186 73.1895 90.9186 50.5908C90.9186 27.9921 72.5987 9.67226 50 9.67226C27.4013 9.67226 9.08144 27.9921 9.08144 50.5908Z" fill="currentColor"/>
            <path d="M93.9676 39.0409C96.393 38.4038 97.8624 35.9116 97.0079 33.5539C95.2932 28.8227 92.871 24.3692 89.8167 20.348C85.8452 15.1192 80.8826 10.7238 75.2124 7.41289C69.5422 4.10194 63.2754 1.94025 56.7698 1.05124C51.7666 0.367541 46.6976 0.446843 41.7345 1.27873C39.2613 1.69328 37.813 4.19778 38.4501 6.62326C39.0873 9.04874 41.5694 10.4717 44.0505 10.1071C47.8511 9.54855 51.7191 9.52689 55.5402 10.0491C60.8642 10.7766 65.9928 12.5457 70.6331 15.2552C75.2735 17.9648 79.3347 21.5619 82.5849 25.841C84.9175 28.9121 86.7997 32.2913 88.1811 35.8758C89.083 38.2158 91.5421 39.6781 93.9676 39.0409Z" fill="currentFill"/>
        </svg>
        <span class="sr-only">Loading...</span>
    </div>

    <div wire:loading.class="hidden">
        @php $report = $this->report; @endphp

        <x-table>
            <x-thead>
                <tr>
                    <x-borderd-th style="position:sticky;inset-inline-start:0;z-index:11;background-color:inherit;">{{ __('messages.account') }}</x-borderd-th>
                    @foreach ($report['columns'] as $column)
                        <x-borderd-th class="!px-2 whitespace-nowrap">{{ $column->name }}</x-borderd-th>
                    @endforeach
                    <x-borderd-th class="!px-2">{{ __('messages.total') }}</x-borderd-th>
                </tr>
                <tr>
                    <x-borderd-th class="!px-2" style="position:sticky;inset-inline-start:0;z-index:11;background-color:inherit;">{{ __('messages.bank_credit_total') }}</x-borderd-th>
                    @foreach ($report['columns'] as $column)
                        @php $header_total = $report['header_totals'][$column->id] ?? 0; @endphp
                        <x-borderd-th class="!px-2">{{ $header_total > 0 ? number_format($header_total, 3) : '-' }}</x-borderd-th>
                    @endforeach
                    <x-borderd-th class="!px-2"></x-borderd-th>
                </tr>
            </x-thead>

            <tbody>
                @forelse ($report['rows'] as $row)
                    <x-tr>
                        <x-borderd-td class="!px-2" style="position:sticky;inset-inline-start:0;z-index:10;background-color:inherit;">{{ $row->name }}</x-borderd-td>
                        @foreach ($report['columns'] as $column)
                            @php $cell = $report['cells'][$row->id][$column->id] ?? 0; @endphp
                            <x-borderd-td class="!px-2 text-center">{{ $cell > 0 ? number_format($cell, 3) : '-' }}</x-borderd-td>
                        @endforeach
                        <x-borderd-td class="!px-2 text-center font-bold">{{ ($report['row_totals'][$row->id] ?? 0) > 0 ? number_format($report['row_totals'][$row->id], 3) : '-' }}</x-borderd-td>
                    </x-tr>
                @empty
                    <x-tr>
                        <x-borderd-td colspan="{{ $report['columns']->count() + 2 }}" class="text-center">{{ __('messages.no_data') ?? '-' }}</x-borderd-td>
                    </x-tr>
                @endforelse
            </tbody>

            <tfoot class="text-xs text-gray-700 uppercase bg-gray-300 dark:bg-gray-700 dark:text-gray-400">
                <tr>
                    <x-borderd-th class="!px-2" style="position:sticky;inset-inline-start:0;z-index:11;">{{ __('messages.total') }}</x-borderd-th>
                    @foreach ($report['columns'] as $column)
                        @php $column_total = $report['column_totals'][$column->id] ?? 0; @endphp
                        <x-borderd-th class="!px-2">{{ $column_total > 0 ? number_format($column_total, 3) : '-' }}</x-borderd-th>
                    @endforeach
                    <x-borderd-th class="!px-2">{{ $report['grand_total'] > 0 ? number_format($report['grand_total'], 3) : '-' }}</x-borderd-th>
                </tr>
                <tr>
                    <x-borderd-th class="!px-2" style="position:sticky;inset-inline-start:0;z-index:11;">{{ __('messages.difference') }}</x-borderd-th>
                    @foreach ($report['columns'] as $column)
                        @php
                            $difference = round(($report['header_totals'][$column->id] ?? 0) - ($report['column_totals'][$column->id] ?? 0), 3);
                        @endphp
                        <x-borderd-th class="!px-2 {{ $difference != 0 ? 'bg-red-200 dark:bg-red-900' : '' }}">{{ $difference != 0 ? number_format($difference, 3) : '-' }}</x-borderd-th>
                    @endforeach
                    @php $grand_difference = round($report['header_grand_total'] - $report['grand_total'], 3); @endphp
                    <x-borderd-th class="!px-2 {{ $grand_difference != 0 ? 'bg-red-200 dark:bg-red-900' : '' }}">{{ $grand_difference != 0 ? number_format($grand_difference, 3) : '-' }}</x-borderd-th>
                </tr>
            </tfoot>
        </x-table>
    </div>

</div>
