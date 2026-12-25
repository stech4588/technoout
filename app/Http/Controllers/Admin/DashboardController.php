<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        if ($user->access_role_id || ! $user->company->isPrimary()) {
            return Inertia::render('admin/companies/dashboard', [
                'company' => $user->company->only('name'),
                'vendorCount' => $user->can('vendors.manage') ? Vendor::where('company_id', $user->company_id)->count() : null,
                'customerCount' => ($user->access_role_id ? in_array('customers.view',$user->accessRole->grants) : $user->can('customers.manage')) ? Customer::where('company_id', $user->company_id)->count() : null,
                'manageTeam' => $user->hasRole('Company Admin'),
            ]);
        }

        abort_unless($user->can('dashboard.view'), 403);

        $currency = BusinessProfile::value('currency') ?: 'PKR';
        $open = Invoice::whereNotIn('status', ['draft', 'paid', 'void']);
        $stats = [];
        $report = ['currency' => $currency];
        $inquiries = $invoices = $topProducts = null;
        if ($user->can('inquiries.manage')) {
            $stats[] = ['label' => 'New inquiries', 'value' => Inquiry::where('status', 'new')->count(), 'href' => '/admin/inquiries'];
            $inquiries = Inquiry::latest()->take(6)->get(['id', 'reference', 'name', 'status']);
        }
        if ($user->can('quotations.manage')) {
            $stats[] = ['label' => 'Active quotations', 'value' => Quotation::whereIn('status', ['draft', 'sent', 'viewed'])->count(), 'href' => '/admin/quotations'];
            $report['accepted'] = Quotation::where('status', 'accepted')->count();
            $report['sent'] = Quotation::whereNotIn('status', ['draft', 'superseded'])->count();
            $topProducts = QuotationItem::whereIn('quotation_id', Quotation::select('id')->where('status', 'accepted'))
                ->join('products', 'products.id', '=', 'quotation_items.product_id')
                ->where('products.company_id', $user->company_id)
                ->groupBy('products.id', 'products.name', 'products.sku')
                ->orderByDesc('quantity')->limit(5)
                ->get(['products.id', 'products.name', 'products.sku', DB::raw('SUM(quotation_items.quantity) as quantity')]);
        }
        if ($user->can('invoices.manage')) {
            $stats[] = ['label' => 'Open invoices', 'value' => (clone $open)->count(), 'href' => '/admin/invoices'];
            $report['overdue'] = (clone $open)->whereDate('due_date', '<', today())->count();
            $report['receivables'] = (clone $open)->where('currency', $currency)->sum(DB::raw('total-paid_amount'));
            $invoices = Invoice::latest()->take(6)->get(['id', 'number', 'customer_name', 'status', 'due_date'])
                ->each(function ($invoice) {
                    if (! in_array($invoice->status, ['draft', 'paid', 'void']) && $invoice->due_date?->lt(today())) {
                        $invoice->status = 'overdue';
                    }
                });
        }
        if ($user->can('payments.manage')) {
            $report['received'] = Payment::whereNull('reversed_at')->whereBetween('paid_at', [today()->startOfMonth(), today()->endOfDay()])
                ->whereHas('invoice', fn ($query) => $query->where('currency', $currency))->sum('amount');
        }
        if ($user->can('products.manage')) {
            $stats[] = ['label' => 'Published products', 'value' => Product::where('is_published', true)->count(), 'href' => '/admin/products'];
        }

        return Inertia::render('admin/dashboard', compact('stats','report','inquiries','invoices','topProducts'));
    }
}
