<?php

namespace App\Livewire\AccountingReports;

use App\Exports\CashDisbursementExport;
use App\Models\Account;
use App\Models\VoucherDetail;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class CashDisbursement extends Component
{
    public $filters;

    public function mount()
    {
        $this->filters =
            [
                'start_date' => today()->startOfMonth()->format('Y-m-d'),
                'end_date' => today()->format('Y-m-d'),
            ];
    }

    public function excel()
    {
        return Excel::download(new CashDisbursementExport('livewire.accounting-reports.excel.cash-disbursement', 'Cash Disbursement from ' . $this->filters['start_date'] . ' to ' . $this->filters['end_date'], $this->report()), 'Cash Disbursement from ' . $this->filters['start_date'] . ' to ' . $this->filters['end_date'] . '.xlsx');
    }

    #[Computed()]
    public function report()
    {
        $locale = app()->getLocale();
        $start_date = $this->filters['start_date'] ?? null;
        $end_date = $this->filters['end_date'] ?? null;
        $valid_range = $start_date && $end_date && $start_date <= $end_date;

        $bank_ids = array_values(array_map('intval', (array) config('constants.bank_accounts_ids', [])));

        $banks = Account::query()
            ->select('id', 'name_en', 'name_ar', 'name_' . $locale . ' as name')
            ->whereIn('id', $bank_ids)
            ->orderBy('name_' . $locale)
            ->get();

        $bank_ids = $banks->pluck('id')->all();

        $report = [
            'banks' => $banks,
            'bank_totals' => [],
            'rows' => collect(),
            'cells' => [],
            'row_totals' => [],
            'column_totals' => [],
            'grand_total' => 0,
            'bank_grand_total' => 0,
        ];

        if (!$valid_range || empty($bank_ids)) {
            return $report;
        }

        // Total credit of each bank account in the selected period (second header row)
        $report['bank_totals'] = VoucherDetail::query()
            ->select('account_id', DB::raw('SUM(credit) as total_credit'))
            ->whereIn('account_id', $bank_ids)
            ->whereHas('voucher', function ($q) use ($start_date, $end_date) {
                $q->where('date', '>=', $start_date);
                $q->where('date', '<=', $end_date);
            })
            ->groupBy('account_id')
            ->pluck('total_credit', 'account_id')
            ->map(fn ($value) => (float) $value)
            ->all();

        // Intersection: total debit of the row account in vouchers where the bank (column) is credited
        $matrix = DB::table('voucher_details as vd')
            ->join('voucher_details as bd', 'bd.voucher_id', '=', 'vd.voucher_id')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->whereNull('vd.deleted_at')
            ->whereNull('bd.deleted_at')
            ->whereNull('v.deleted_at')
            ->whereIn('bd.account_id', $bank_ids)
            ->where('bd.credit', '>', 0)
            ->where('vd.debit', '>', 0)
            ->whereRaw('vd.account_id != bd.account_id')
            ->where('v.date', '>=', $start_date)
            ->where('v.date', '<=', $end_date)
            ->select('vd.account_id as row_account_id', 'bd.account_id as bank_account_id', DB::raw('SUM(vd.debit) as total'))
            ->groupBy('vd.account_id', 'bd.account_id')
            ->get();

        $cells = [];
        $row_ids = [];
        foreach ($matrix as $item) {
            $cells[$item->row_account_id][$item->bank_account_id] = (float) $item->total;
            $row_ids[] = $item->row_account_id;
        }

        $rows = Account::query()
            ->select('id', 'name_en', 'name_ar', 'name_' . $locale . ' as name')
            ->whereIn('id', array_unique($row_ids))
            ->orderBy('name_' . $locale)
            ->get();

        $row_totals = [];
        $column_totals = [];
        foreach ($cells as $row_id => $columns) {
            $row_totals[$row_id] = array_sum($columns);
            foreach ($columns as $bank_id => $value) {
                $column_totals[$bank_id] = ($column_totals[$bank_id] ?? 0) + $value;
            }
        }

        $report['rows'] = $rows;
        $report['cells'] = $cells;
        $report['row_totals'] = $row_totals;
        $report['column_totals'] = $column_totals;
        $report['grand_total'] = array_sum($row_totals);
        $report['bank_grand_total'] = array_sum($report['bank_totals']);

        return $report;
    }

    public function render()
    {
        return view('livewire.accounting-reports.cash-disbursement')->title(__('messages.cash_disbursement'));
    }
}
