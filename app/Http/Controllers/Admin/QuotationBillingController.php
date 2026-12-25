<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Services\Audit;
use App\Services\CompanyLedger;
use App\Services\QuotationBilling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class QuotationBillingController extends Controller
{
    public function index()
    {
        return Inertia::render('admin/billing/index', [
            'quotes' => Quotation::where('status', 'accepted')->latest('id')
                ->paginate(20, ['id', 'number', 'customer_name', 'currency', 'total']),
        ]);
    }

    public function show(Quotation $quotation, QuotationBilling $billing)
    {
        abort_unless($quotation->status === 'accepted', 422, 'Only accepted quotations can be billed.');

        return Inertia::render('admin/billing/quotation', [
            'quotation' => $quotation->only(['id', 'number', 'customer_name', 'currency']),
            'lines' => array_values($billing->lines($quotation)),
            'invoices' => Invoice::where('quotation_id', $quotation->id)->latest('id')
                ->get(['id', 'number', 'status', 'total', 'approved_at', 'billing_key']),
            'legacyInvoice' => $billing->hasLegacyInvoice($quotation),
            'fulfilmentKey' => (string) Str::uuid(),
            'invoiceKey' => (string) Str::uuid(),
        ]);
    }

    public function fulfil(Request $request, Quotation $quotation, QuotationBilling $billing)
    {
        $data = $request->validate([
            ...$this->lineRules(),
            'reference' => ['required', 'string', 'max:100'],
        ]);
        $billing->recordFulfilment($quotation, $data, $request->user()->id);

        return to_route('admin.quotations.billing', $quotation)->with('success', 'Fulfilment recorded.');
    }

    public function invoice(Request $request, Quotation $quotation, QuotationBilling $billing)
    {
        $data = $request->validate($this->lineRules());
        $invoice = $billing->createInvoice($quotation, $data, $request->user()->id);

        return to_route('admin.resources.edit', ['invoices', $invoice->id])->with('success', 'Draft invoice created.');
    }

    public function approve(Request $request, Invoice $invoice)
    {
        DB::transaction(function () use ($request, $invoice) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            abort_unless($invoice->billing_key && $invoice->status === 'draft', 422, 'Only a draft invoice can be approved.');
            abort_if($invoice->prepared_by === $request->user()->id, 403, 'A different user must approve this invoice.');
            if ($invoice->approved_at) {
                return;
            }

            $invoice->update(['approved_at' => now(), 'approved_by' => $request->user()->id]);
            Audit::record('invoice.approved', $invoice);
        });

        return back()->with('success', 'Invoice approved.');
    }

    public function issue(Request $request, Invoice $invoice, CompanyLedger $ledger)
    {
        DB::transaction(function () use ($request, $invoice, $ledger) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->issued_at && $invoice->status !== 'void') {
                return;
            }

            abort_unless($invoice->billing_key && $invoice->status === 'draft' && $invoice->approved_at, 422, 'Approve the invoice before issuing it.');
            $invoice->update(['status' => 'issued', 'issued_at' => now(), 'issued_by' => $request->user()->id]);
            $ledger->sale($invoice);
            Audit::record('invoice.issued', $invoice);
        }, 3);

        return back()->with('success', 'Invoice issued and posted.');
    }

    private function lineRules(): array
    {
        return [
            'request_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.quotation_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
        ];
    }
}
