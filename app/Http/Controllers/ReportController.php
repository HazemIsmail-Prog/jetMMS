<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Title;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Account;
use App\Models\VoucherDetail;
use App\Http\Resources\AccountResource;
use App\Http\Resources\UserResource;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\DailyReviewExport;
use App\Models\IncomeInvoice;
use App\Models\OtherIncomeCategory;
use App\Models\OrderStatus;
use App\Models\Status;

class ReportController extends Controller
{
    public function invoices()
    {
        return view('pages.reports.invoices');
    }
    public function getData(Request $request)
    {

        $departments = Department::query()
            ->select('id', 'is_service', 'name_ar', 'name_en')
            ->where('is_service', true)
            ->get();

        $titles = Title::query()
            ->select('id', 'name_ar', 'name_en')
            ->whereIn('id', Title::TECHNICIANS_GROUP)
            ->get();

        $technicians = User::query()
            ->whereIn('title_id', Title::TECHNICIANS_GROUP)
            ->whereHas('orders_technician', function ($q) use ($request) {
                $q->whereDate('completed_at', '>=', $request->start_date);
                $q->whereDate('completed_at', '<=', $request->end_date);
            })
            ->select('id', 'name_ar', 'name_en', 'title_id', 'department_id')
            ->orderBy('title_id')
            ->orderBy('name_ar')
            ->get();

        $orders = Order::query()
            ->select('id', 'technician_id')
            ->whereDate('completed_at', '>=', $request->start_date)
            ->whereDate('completed_at', '<=', $request->end_date)
            ->get();

        $invoices = Invoice::query()
            ->select('invoices.id', 'invoices.order_id', 'invoices.payment_status', 'invoices.discount', 'invoices.delivery')
            ->join('orders', 'invoices.order_id', '=', 'orders.id')
            ->addSelect('orders.technician_id')
            ->whereDate('invoices.created_at', '>=', $request->start_date)
            ->whereDate('invoices.created_at', '<=', $request->end_date)
            ->whereNull('invoices.deleted_at')
            ->withSum(['invoice_details as servicesAmountSum' => function ($q) {
                $q->whereHas('service', function ($q) {
                    $q->where('type', 'service');
                });
            }], DB::raw('quantity * price'))

            ->withSum(['invoice_details as invoiceDetailsPartsAmountSum' => function ($q) {
                $q->whereHas('service', function ($q) {
                    $q->where('type', 'part');
                });
            }], DB::raw('quantity * price'))

            ->withSum(['invoice_part_details as internalPartsAmountSum' => function ($q) {
                $q->where('type', 'internal');
            }], DB::raw('quantity * price'))

            ->withSum(['invoice_part_details as externalPartsAmountSum' => function ($q) {
                $q->where('type', 'external');
            }], DB::raw('quantity * price'))

            ->withSum(['payments as totalCashAmountSum' => function ($q) {
                $q->where('method', 'cash');
            }], 'amount')

            ->withSum(['payments as totalKnetAmountSum' => function ($q) {
                $q->where('method', 'knet');
            }], 'amount')

            ->get();

        return response()->json([
            'departments' => $departments,
            'technicians' => $technicians,
            'orders' => $orders,
            'invoices' => $invoices,
            'titles' => $titles,
        ]);
    }

    public function trial_balance(Request $request)
    {

        abort_if(!auth()->user()->hasPermission('trial_balance_report'), 403);

        
        
        if($request->wantsJson()){

            $start_date = $request->start_date;

            $end_date = $request->end_date;

            $opening_voucher_details = VoucherDetail::query()
                ->select(
                    'account_id', 
                    DB::raw('SUM(debit) as opening_debit'),
                    DB::raw('SUM(credit) as opening_credit'),
                    
                    )
                ->whereHas('voucher', function ($query) use ($start_date) {
                    $query->where('date', '<', $start_date);
                })
                ->groupBy('account_id')
                ->get()->toArray();

          
            $transactions_voucher_details = VoucherDetail::query()
                ->select(
                    'account_id', 
                    DB::raw('SUM(debit) as transactions_debit'),
                    DB::raw('SUM(credit) as transactions_credit'),
                    
                    )
                ->whereHas('voucher', function ($query) use ($start_date,$end_date) {
                    $query->where('date', '>=', $start_date);
                    $query->where('date', '<=', $end_date);
                })
                ->groupBy('account_id')
                ->get()->toArray();


         
            $accounts = Account::query()
                ->where('level', 3)
                ->orderBy('account_id')
                ->get()
        ;

            return [
                'accounts' => AccountResource::collection($accounts),
                'opening_voucher_details' => $opening_voucher_details,
                'transactions_voucher_details' => $transactions_voucher_details,
            ];
        }
        return view('pages.reports.trial_balance');
    }

    public function daily_review(Request $request)
    {
        abort_if(!auth()->user()->hasPermission('daily_review_report'), 403);

        if ($request->wantsJson()) {

            $departments = Department::query()
                ->where('is_service', true)
                ->get();

            $titles = Title::query()
                ->whereIn('id', Title::TECHNICIANS_GROUP)
                ->orderBy('id')
                ->get();

            $technicians = User::query()
            ->whereIn('users.title_id', Title::TECHNICIANS_GROUP)
            // ->join('orders', 'orders.technician_id', '=', 'users.id')
            // ->join('invoices', 'invoices.order_id', '=', 'orders.id')
            // ->whereDate('invoices.created_at', '>=', $request->start_date)
            // ->whereDate('invoices.created_at', '<=', $request->end_date)
            // ->whereNull('invoices.deleted_at')
            // ->select(
            //     'users.id',
            //     'users.department_id',
            //     'users.name_'.app()->getLocale(),
            //     'users.title_id',
            //     DB::raw('COALESCE(SUM(invoices.discount), 0) as total_discount'),
            //     DB::raw('COALESCE(SUM(invoices.delivery), 0) as total_delivery'),
            // )
            // ->groupBy('users.id', 'users.department_id', 'users.name_'.app()->getLocale(), 'users.title_id')
            ->get();

            $invoices = Invoice::query()
            ->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->join('users', 'users.id', '=', 'orders.technician_id')
            ->whereDate('invoices.created_at', '>=', $request->start_date)
            ->whereDate('invoices.created_at', '<=', $request->end_date)
            ->whereNull('invoices.deleted_at')
            ->select(
                'orders.technician_id', 
                'orders.department_id', 
                'users.title_id', 
                DB::raw('SUM(invoices.discount) as total_discount'),
                DB::raw('SUM(invoices.delivery) as total_delivery'),
            )
            ->groupBy('orders.technician_id', 'orders.department_id', 'users.title_id')
            ->get();


            $invoices_details = DB::table('invoice_details')
            ->join('invoices', 'invoice_details.invoice_id', '=', 'invoices.id')
            ->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->join('users', 'users.id', '=', 'orders.technician_id')
            ->whereDate('invoices.created_at', '>=', $request->start_date)
            ->whereDate('invoices.created_at', '<=', $request->end_date)
            ->whereNull('invoices.deleted_at')
            ->select(
                'orders.technician_id',
                'orders.department_id',
                'users.title_id',
                DB::raw('SUM(invoice_details.quantity * invoice_details.price) as total_amount'),
            )
            ->groupBy('orders.technician_id', 'orders.department_id', 'users.title_id')
            ->get();

            $invoices_part_details = DB::table('invoice_part_details')
            ->join('invoices', 'invoice_part_details.invoice_id', '=', 'invoices.id')
            ->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->join('users', 'users.id', '=', 'orders.technician_id')
            ->whereDate('invoices.created_at', '>=', $request->start_date)
            ->whereDate('invoices.created_at', '<=', $request->end_date)
            ->whereNull('invoices.deleted_at')
            ->select(
                'orders.technician_id',
                'orders.department_id',
                'users.title_id',
                DB::raw('SUM(invoice_part_details.quantity * invoice_part_details.price) as total_amount'),
            )
            ->groupBy('orders.technician_id', 'orders.department_id', 'users.title_id')
            ->get();

            // Get voucher_details with join, only for relevant date range
            $voucher_details = DB::table('voucher_details')
            ->join('vouchers', 'voucher_details.voucher_id', '=', 'vouchers.id')
            ->whereBetween('vouchers.date', [$request->start_date, $request->end_date])
            ->whereNull('voucher_details.deleted_at')
            ->select(
                'account_id',
                'user_id',
                DB::raw("SUM(CASE WHEN cost_center_id = 1 THEN debit - credit ELSE 0 END) as services_vouchers_total"),
                DB::raw("SUM(CASE WHEN cost_center_id = 2 THEN debit - credit ELSE 0 END) as parts_vouchers_total"),
                DB::raw("SUM(CASE WHEN cost_center_id = 3 THEN debit - credit ELSE 0 END) as delivery_vouchers_total"),
                DB::raw("SUM(debit - credit) as total"),
            )
            ->groupBy('account_id', 'user_id')
            ->get();

            $technicians_data = [];
            foreach ($technicians as $technician) {

                $total_delivery = $invoices->where('technician_id', $technician->id)->sum('total_delivery');
                $total_discount = $invoices->where('technician_id', $technician->id)->sum('total_discount');
                $invoice_details_total = $invoices_details->where('technician_id', $technician->id)->sum('total_amount');
                $invoice_part_details_total = $invoices_part_details->where('technician_id', $technician->id)->sum('total_amount');
    
                $income_account_id = $departments->where('id', $technician->department_id)->first()->income_account_id;
                $cost_account_id = $departments->where('id', $technician->department_id)->first()->cost_account_id;
                $internal_parts_account_id = $departments->where('id', $technician->department_id)->first()->internal_parts_account_id;
                
                $services_voucher_details_total = abs($voucher_details->where('user_id', $technician->id)->where('account_id', $income_account_id)->sum('services_vouchers_total'));
                $parts_voucher_details_total = abs($voucher_details->where('user_id', $technician->id)->where('account_id', $income_account_id)->sum('parts_vouchers_total'));
                $delivery_voucher_details_total = abs($voucher_details->where('user_id', $technician->id)->where('account_id', $income_account_id)->sum('delivery_vouchers_total'));


                $income_account_total = abs($voucher_details->where('user_id', $technician->id)->where('account_id', $income_account_id)->sum('total'));
                $cost_account_total = abs($voucher_details->where('user_id', $technician->id)->where('account_id', $cost_account_id)->sum('total'));
                $internal_parts_account_total = $voucher_details->where('user_id', $technician->id)->where('account_id', $internal_parts_account_id)->sum('total');
               
                $technicians_data[] = [
                    'id' => $technician->id,
                    'department_id' => $technician->department_id,
                    'title_id' => $technician->title_id,
                    'name' => $technician->{'name_'.app()->getLocale()},
                    'invoices_total' => $invoice_details_total + $invoice_part_details_total + $total_delivery - $total_discount,
                    'services_vouchers_total' => $services_voucher_details_total,
                    'parts_vouchers_total' => $parts_voucher_details_total,
                    'delivery_vouchers_total' => $delivery_voucher_details_total,
                    'income_account_total' => $income_account_total,
                    'cost_account_total' => $cost_account_total,
                    'internal_parts_account_total' => $internal_parts_account_total,
                ];
            }

            $income_invoices = IncomeInvoice::query()
                ->select('other_income_category_id', DB::raw('SUM(amount) as total_amount'))
                ->whereDate('date', '>=', $request->start_date)
                ->whereDate('date', '<=', $request->end_date)
                ->groupBy('other_income_category_id')
                ->get()->toArray();

            return response()->json([
                'income_invoices' => $income_invoices,
                'departments' => $departments,
                'titles' => $titles,
                'technicians' => $technicians_data,
                'voucher_details' => $voucher_details,
            ]);
        }

        $otherIncomeCategories = OtherIncomeCategory::all();

        return view('pages.reports.daily_review', compact('otherIncomeCategories'));
    }

    public function daily_review_exportToExcel(Request $request)
    {
        abort_if(!auth()->user()->hasPermission('daily_review_report'), 403);

        // Eager load related accounts for departments to avoid N+1 in frontend
        $departments = Department::query()
            ->where('is_service', true)
            ->get()
        ;

        // Get titles in one query, ordered
        $titles = Title::query()
            ->whereIn('id', Title::TECHNICIANS_GROUP)
            ->orderBy('id')
            ->get();

        // Get technicians in one query, only those in service departments and with relevant title
        $departmentIds = $departments->pluck('id');
        $technicians = User::query()
            ->whereIn('department_id', $departmentIds)
            ->whereIn('title_id', Title::TECHNICIANS_GROUP)
            ->select('id', 'department_id', 'name_ar', 'name_en', 'title_id')
            ->get();

        // Aggregate invoices per technician in SQL instead of loading every invoice/detail row
        // (plotting all invoice ids into an IN() list exceeds MySQL's prepared-statement
        // placeholder limit on long periods: SQLSTATE 1390 - too many placeholders)
        $invoice_totals_by_technician = Invoice::query()
            ->select(
                'orders.technician_id',
                DB::raw('COALESCE(SUM(invoices.delivery), 0) as delivery_total'),
                DB::raw('COALESCE(SUM(invoices.discount), 0) as discount_total')
            )
            ->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->whereDate('invoices.created_at', '>=', $request->start_date)
            ->whereDate('invoices.created_at', '<=', $request->end_date)
            ->whereNull('invoices.deleted_at')
            ->groupBy('orders.technician_id')
            ->get()
            ->keyBy('technician_id');

        $invoice_details_by_technician = DB::table('invoice_details')
            ->join('invoices', 'invoices.id', '=', 'invoice_details.invoice_id')
            ->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->whereDate('invoices.created_at', '>=', $request->start_date)
            ->whereDate('invoices.created_at', '<=', $request->end_date)
            ->whereNull('invoices.deleted_at')
            ->whereNull('invoice_details.deleted_at')
            ->select(
                'orders.technician_id',
                DB::raw('SUM(invoice_details.quantity * invoice_details.price) as total_amount')
            )
            ->groupBy('orders.technician_id')
            ->get()
            ->keyBy('technician_id');

        $invoice_part_details_by_technician = DB::table('invoice_part_details')
            ->join('invoices', 'invoices.id', '=', 'invoice_part_details.invoice_id')
            ->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->whereDate('invoices.created_at', '>=', $request->start_date)
            ->whereDate('invoices.created_at', '<=', $request->end_date)
            ->whereNull('invoices.deleted_at')
            ->select(
                'orders.technician_id',
                DB::raw('SUM(invoice_part_details.quantity * invoice_part_details.price) as total_amount')
            )
            ->groupBy('orders.technician_id')
            ->get()
            ->keyBy('technician_id');

        // Aggregate voucher details per user / cost center / account in SQL; only the
        // groupings actually used below (cost centers 1-3, department accounts) are loaded
        $department_account_ids = $departments->pluck('income_account_id')
            ->merge($departments->pluck('cost_account_id'))
            ->merge($departments->pluck('internal_parts_account_id'))
            ->filter()
            ->unique()
            ->values();

        $voucher_sums_by_user = DB::table('voucher_details')
            ->select(
                'voucher_details.user_id',
                'voucher_details.cost_center_id',
                'voucher_details.account_id',
                DB::raw('SUM(voucher_details.debit) as debit_total'),
                DB::raw('SUM(voucher_details.credit) as credit_total')
            )
            ->join('vouchers', 'voucher_details.voucher_id', '=', 'vouchers.id')
            ->whereBetween('vouchers.date', [$request->start_date, $request->end_date])
            ->whereNull('voucher_details.deleted_at')
            ->whereIn('voucher_details.user_id', $technicians->pluck('id'))
            ->where(function ($q) use ($department_account_ids) {
                $q->whereIn('voucher_details.cost_center_id', [1, 2, 3]);

                if ($department_account_ids->isNotEmpty()) {
                    $q->orWhereIn('voucher_details.account_id', $department_account_ids);
                }
            })
            ->groupBy('voucher_details.user_id', 'voucher_details.cost_center_id', 'voucher_details.account_id')
            ->get()
            ->groupBy('user_id');

        $departments_by_id = $departments->keyBy('id');
        $titles_by_id = $titles->keyBy('id');

        $technicians_data = $technicians->map(function ($technician) use ($departments_by_id, $titles_by_id, $invoice_totals_by_technician, $invoice_details_by_technician, $invoice_part_details_by_technician, $voucher_sums_by_user) {

            $technician_department = $departments_by_id->get($technician->department_id);
            $technician_title = $titles_by_id->get($technician->title_id);

            $invoice_totals = $invoice_totals_by_technician->get($technician->id);
            $technician_invoice_delivery = $invoice_totals ? $invoice_totals->delivery_total : 0;
            $technician_invoice_discount = $invoice_totals ? $invoice_totals->discount_total : 0;

            $technician_invoice_details = $invoice_details_by_technician->get($technician->id)?->total_amount ?? 0;
            $technician_invoice_part_details = $invoice_part_details_by_technician->get($technician->id)?->total_amount ?? 0;
            $technician_invoices_total = $technician_invoice_details + $technician_invoice_part_details + $technician_invoice_delivery - $technician_invoice_discount;

            $income_account_id = $technician_department->income_account_id;
            $cost_account_id = $technician_department->cost_account_id;
            $internal_parts_account_id = $technician_department->internal_parts_account_id;

            $technician_voucher_details = $voucher_sums_by_user->get($technician->id) ?? collect();

            $sum_by_cost_center = fn ($cost_center_id) => $technician_voucher_details->where('cost_center_id', $cost_center_id)->sum('debit_total') - $technician_voucher_details->where('cost_center_id', $cost_center_id)->sum('credit_total');
            $sum_by_account = fn ($account_id) => $account_id ? ($technician_voucher_details->where('account_id', $account_id)->sum('debit_total') - $technician_voucher_details->where('account_id', $account_id)->sum('credit_total')) : 0;

            $technician_services_voucher_details_total = $sum_by_cost_center(1);
            $technician_parts_voucher_details_total = $sum_by_cost_center(2);
            $technician_delivery_voucher_details_total = $sum_by_cost_center(3);
            $technician_income_voucher_details_total = $sum_by_account($income_account_id);
            $technician_cost_voucher_details_total = $sum_by_account($cost_account_id);
            $technician_internal_parts_voucher_details_total = $sum_by_account($internal_parts_account_id);

            $technician_visible = $technician_invoices_total + $technician_services_voucher_details_total + $technician_parts_voucher_details_total + $technician_delivery_voucher_details_total + $technician_income_voucher_details_total + $technician_cost_voucher_details_total + $technician_internal_parts_voucher_details_total !== 0;

            return [
                'title_id' => $technician->title_id,
                'department_id' => $technician->department_id,
                'name' => $technician->name_ar,
                'title' => $technician_title->name_ar,
                'department' => $technician_department->name_ar,
                'invoices_total' => round($technician_invoices_total,3),
                'part_difference' => round($technician_internal_parts_voucher_details_total,3),
                'services' => round(abs($technician_services_voucher_details_total),3),
                'parts' => round(abs($technician_parts_voucher_details_total) + $technician_internal_parts_voucher_details_total,3),
                'delivery' => round(abs($technician_delivery_voucher_details_total),3),
                'income' => round(abs($technician_income_voucher_details_total),3),
                'cost' => round(abs($technician_cost_voucher_details_total),3),
                'visible' => $technician_visible,
            ];

        });


        $data = [
            'technicians_data' => $technicians_data,
            'titles' => $titles,
            'departments' => $departments,
        ];


        return Excel::download(new DailyReviewExport('excels.daily-review', 'DailyReview', $data), 'DailyReview.xlsx');  //Excel

    }

    public function income_report(Request $request)
    {

        abort_if(!auth()->user()->hasPermission('income_report'), 403);

        if($request->wantsJson()){

            $otherIncomeCategories = OtherIncomeCategory::all();
            $departments = Department::query()
                ->where('is_service', true)
                ->get()
            ;

            $other_income_categories_account_ids = $otherIncomeCategories->pluck('income_account_id');
            $departments_account_ids = $departments->pluck('income_account_id');
            $income_account_ids = $other_income_categories_account_ids->merge($departments_account_ids)->unique()->values()->all();
        
            $voucher_details = VoucherDetail::query()
                ->whereIn('account_id', $income_account_ids)
                ->join('vouchers', 'voucher_details.voucher_id', '=', 'vouchers.id')
                ->whereDate('vouchers.date', '>=', $request->start_date)
                ->whereDate('vouchers.date', '<=', $request->end_date)
                ->whereNull('voucher_details.deleted_at')
                ->select('voucher_details.account_id', DB::raw('SUM(voucher_details.debit) as total_debit'), DB::raw('SUM(voucher_details.credit) as total_credit'))
                ->groupBy('voucher_details.account_id')
                ->get();

            return response()->json([
                'voucher_details' => $voucher_details,
                'otherIncomeCategories' => $otherIncomeCategories,
                'departments' => $departments,
            ]);
        }


        return view('pages.reports.income_report');
    }


    public function dispatchingHistory(Request $request)
    {
        abort_if(!auth()->user()->hasPermission('dispatching_history_report'), 403);

        
        if($request->wantsJson()){
            $query = OrderStatus::query()
                ->orderBy('order_id', 'desc')
                ->orderBy('created_at', 'desc')
                ->with('order')
                ->with('status');

                if($request->has('order_number') && $request->order_number !== null){
                    $query->where('order_id', $request->order_number);
                }

                if($request->has('user_ids') && $request->user_ids !== null){
                    $query->whereIn('user_id', $request->user_ids);
                }

                if($request->has('status_ids') && $request->status_ids !== null){
                    $query->whereIn('status_id', $request->status_ids);
                }
                
                if($request->has('department_ids')){
                    $query->whereHas('order', function($query) use ($request){
                        $query->whereIn('department_id', $request->department_ids);
                    });
                }
                if($request->has('technician_ids')){
                    $query->whereHas('order', function($query) use ($request){
                        $query->whereIn('technician_id', $request->technician_ids);
                    });
                }

                if($request->has('start_created_at') && $request->start_created_at !== null){
                    $query->whereDate('created_at', '>=', $request->start_created_at);
                }
                if($request->has('end_created_at') && $request->end_created_at !== null){
                    $query->whereDate('created_at', '<=', $request->end_created_at);
                }

                $order_statuses = $query->paginate(50);
            return response()->json($order_statuses);
        }

        $users = User::query()
            ->select('id', 'name_ar', 'name_en')
            ->get();

        $departments = Department::query()
            ->select('id', 'name_ar', 'name_en')
            ->get();

        $technicians = User::query()
            ->select('id', 'name_ar', 'name_en')
            ->whereIn('title_id', Title::TECHNICIANS_GROUP)
            ->get();

        $statuses = Status::query()
            ->select('id', 'name_ar', 'name_en')
            ->get();

        return view('pages.reports.dispatching_history', compact('users', 'departments', 'technicians', 'statuses'));
    }
}
