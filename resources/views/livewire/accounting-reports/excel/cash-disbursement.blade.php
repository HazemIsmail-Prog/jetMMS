    <table>
        <thead>
            <tr>
                <th>{{ __('messages.account') }}</th>
                @foreach ($data['banks'] as $bank)
                    <th>{{ $bank->name }}</th>
                @endforeach
                <th>{{ __('messages.total') }}</th>
            </tr>
            <tr>
                <th>{{ __('messages.bank_credit_total') }}</th>
                @foreach ($data['banks'] as $bank)
                    @php $bank_total = $data['bank_totals'][$bank->id] ?? 0; @endphp
                    <th>{{ $bank_total > 0 ? $bank_total : '' }}</th>
                @endforeach
                <th></th>
            </tr>
        </thead>

        <tbody>
            @foreach ($data['rows'] as $row)
                <tr>
                    <td>{{ $row->name }}</td>
                    @foreach ($data['banks'] as $bank)
                        @php $cell = $data['cells'][$row->id][$bank->id] ?? 0; @endphp
                        <td>{{ $cell > 0 ? $cell : '' }}</td>
                    @endforeach
                    <td>{{ ($data['row_totals'][$row->id] ?? 0) > 0 ? $data['row_totals'][$row->id] : '' }}</td>
                </tr>
            @endforeach

            <tr>
                <td><b>{{ __('messages.total') }}</b></td>
                @foreach ($data['banks'] as $bank)
                    @php $column_total = $data['column_totals'][$bank->id] ?? 0; @endphp
                    <td>{{ $column_total > 0 ? $column_total : '' }}</td>
                @endforeach
                <td>{{ $data['grand_total'] > 0 ? $data['grand_total'] : '' }}</td>
            </tr>
            <tr>
                <td><b>{{ __('messages.difference') }}</b></td>
                @foreach ($data['banks'] as $bank)
                    @php $difference = round(($data['bank_totals'][$bank->id] ?? 0) - ($data['column_totals'][$bank->id] ?? 0), 3); @endphp
                    <td>{{ $difference != 0 ? $difference : '' }}</td>
                @endforeach
                @php $grand_difference = round($data['bank_grand_total'] - $data['grand_total'], 3); @endphp
                <td>{{ $grand_difference != 0 ? $grand_difference : '' }}</td>
            </tr>
        </tbody>
    </table>
