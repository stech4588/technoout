<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Jobs\SendDocumentEmail;
use App\Models\{BusinessProfile,EmailMessage,Inquiry,Invoice,Payment,Quotation};
use App\Services\{Audit,CompanyLedger,DocumentNumber,FinancialCalculator};
use App\Services\DocumentPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class DocumentController extends Controller {
    public function quote(Inquiry $inquiry){abort_if($inquiry->status==='spam',422,'Spam requests cannot be quoted.');$q=DB::transaction(function()use($inquiry){$p=BusinessProfile::firstOrFail();$q=Quotation::create(['inquiry_id'=>$inquiry->id,'branch_id'=>$inquiry->branch_id,'requires_approval'=>true,'prepared_by'=>auth()->id(),'number'=>DocumentNumber::next('quotation',$p->quote_prefix),'customer_name'=>$inquiry->name,'customer_company'=>$inquiry->company,'customer_email'=>$inquiry->email,'customer_phone'=>$inquiry->phone,'issue_date'=>today(),'expires_at'=>today()->addDays($p->quote_valid_days),'currency'=>$p->currency,'public_token'=>Str::uuid(),'business_snapshot'=>$p->toArray(),'terms'=>'Prices are valid until the expiry date. Installation and delivery are subject to the final scope.']);foreach($inquiry->items as $item)$q->items()->create(['product_id'=>$item->product_id,'description'=>$item->description,'quantity'=>$item->quantity,'unit_price'=>0,'tax_rate'=>0,'total'=>0]);$inquiry->update(['status'=>'quoted']);Audit::record('quotation.created',$q);return $q;});return redirect()->route('admin.resources.edit',['quotations',$q->id])->with('success','Quotation created. Add pricing, then send it.');}
    public function updateQuotation(Request $request,Quotation $quotation){abort_unless($quotation->status==='draft' && !$quotation->approved_at,422,'Only unapproved draft quotations can be edited.');$data=$request->validate(['customer_name'=>'required|string|max:190','customer_company'=>'nullable|string|max:190','customer_email'=>'required|email|max:190','customer_phone'=>'nullable|string|max:50','expires_at'=>'required|date|after_or_equal:today','discount'=>'nullable|numeric|min:0','notes'=>'nullable|string|max:10000','terms'=>'nullable|string|max:20000','print_details'=>'sometimes|array:customer_address,ship_to,reference,responsibilities,lead_time,payment_terms,warranty','print_details.customer_address'=>'nullable|string|max:500','print_details.ship_to'=>'nullable|string|max:500','print_details.reference'=>'nullable|string|max:150','print_details.responsibilities'=>'nullable|string|max:3000','print_details.lead_time'=>'nullable|string|max:500','print_details.payment_terms'=>'nullable|string|max:3000','print_details.warranty'=>'nullable|string|max:3000','items'=>'required|array|min:1|max:100','items.*.unit'=>'nullable|string|max:20','items.*.product_id'=>['nullable',Rule::exists('products','id')->where('company_id',$quotation->company_id)],'items.*.description'=>'required|string|max:500','items.*.quantity'=>'required|numeric|min:0.01|max:100000','items.*.unit_price'=>'required|numeric|min:0|max:999999999999.99','items.*.tax_rate'=>'nullable|numeric|min:0|max:100']);$totals=FinancialCalculator::totals($data['items'],(float)($data['discount']??0));DB::transaction(function()use($quotation,$data,$totals){$quotation=Quotation::lockForUpdate()->findOrFail($quotation->id);abort_unless($quotation->status==='draft' && !$quotation->approved_at,422,'Only unapproved draft quotations can be edited.');$before=$quotation->toArray();$quotation->update([...collect($data)->except('items')->all(),'prepared_by'=>auth()->id(),...collect($totals)->except('items')->all()]);$quotation->items()->delete();foreach($totals['items'] as $item)$quotation->items()->create($item);Audit::record('quotation.updated',$quotation,$before,$quotation->fresh()->toArray());});return back()->with('success','Quotation recalculated and saved.');}
    public function payment(Request $request, Invoice $invoice)
    {
        $data = $request->validate([
            'request_key' => 'sometimes|uuid',
            'amount' => 'required|numeric|decimal:0,2|min:0.01',
            'paid_at' => 'required|date_format:Y-m-d|before_or_equal:today',
            'method' => 'required|in:bank,cash,cheque,other',
            'reference' => 'nullable|string|max:190',
            'notes' => 'nullable|string|max:5000',
        ]);

        return DB::transaction(function () use ($request, $invoice, $data) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if (isset($data['request_key']) && $invoice->payments()->where('request_key', $data['request_key'])->exists()) {
                return back()->with('success', 'Payment already recorded.');
            }
            abort_if(in_array($invoice->status, ['draft', 'void', 'paid']) || ($invoice->billing_key && !$invoice->issued_at), 422, 'Payments require an open issued invoice.');
            $balance = round((float) $invoice->total - (float) $invoice->payments()->whereNull('reversed_at')->sum('amount'), 2);
            abort_if((float) $data['amount'] > $balance, 422, 'Payment exceeds the outstanding balance.');
            $payment = $invoice->payments()->create([...$data, 'recorded_by' => $request->user()->id, 'branch_id' => $invoice->branch_id]);
            $this->syncPaymentStatus($invoice);
            app(CompanyLedger::class)->customerPayment($invoice, $payment);
            Audit::record('payment.recorded', $payment);
            return back()->with('success', 'Payment recorded.');
        }, 3);
    }

    public function reversePayment(Request $request, Payment $payment)
    {
        $data = $request->validate(['reason' => 'required|string|max:2000']);
        DB::transaction(function () use ($request, $payment, $data) {
            $invoice = $payment->invoice()->lockForUpdate()->firstOrFail();
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            abort_if($payment->reversed_at, 422, 'This payment has already been reversed.');
            $payment->update(['reversed_at' => now(), 'reversed_by' => $request->user()->id, 'reversal_reason' => $data['reason']]);
            $this->syncPaymentStatus($invoice);
            app(CompanyLedger::class)->reverse('customer_payment', $payment->id, 'record');
            Audit::record('payment.reversed', $payment, [], ['reason' => $data['reason']]);
        }, 3);
        return back()->with('success', 'Payment reversed.');
    }

    public function voidInvoice(Request $request, Invoice $invoice)
    {
        $data = $request->validate(['reason' => 'required|string|max:2000']);

        DB::transaction(function () use ($invoice, $data) {
            if ($invoice->billing_key && $invoice->quotation_id) {
                Quotation::query()->whereKey($invoice->quotation_id)->lockForUpdate()->firstOrFail();
            }

            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            abort_if($invoice->payments()->whereNull('reversed_at')->exists(), 422, 'Reverse active payments before voiding the invoice.');
            abort_if($invoice->status === 'void', 422, 'Invoice is already void.');
            abort_if($invoice->emailMessages()->where('status', 'queued')->exists(), 422, 'Wait for queued delivery before voiding.');
            $before = $invoice->only('status');
            $invoice->update(['status' => 'void', 'void_reason' => $data['reason'], 'voided_at' => now()]);
            app(CompanyLedger::class)->reverse('sales_invoice', $invoice->id, 'issue');
            Audit::record('invoice.voided', $invoice, $before, $invoice->only('status'));
        }, 3);

        return back()->with('success', 'Invoice voided.');
    }

    public function approveQuotation(Request $request, Quotation $quotation)
    {
        DB::transaction(function () use ($request, $quotation) {
            $quotation = Quotation::lockForUpdate()->findOrFail($quotation->id);
            abort_unless($quotation->status === 'draft' && $quotation->total > 0, 422, 'Approve a priced draft quotation.');
            abort_if($quotation->prepared_by === $request->user()->id, 403, 'A different user must approve this quotation.');

            if (!$quotation->approved_at) {
                $quotation->update(['approved_at' => now(), 'approved_by' => $request->user()->id]);
                Audit::record('quotation.approved', $quotation);
            }
        }, 3);

        return back()->with('success', 'Quotation approved.');
    }

    public function reopenQuotation(Quotation $quotation)
    {
        DB::transaction(function () use ($quotation) {
            $quotation = Quotation::lockForUpdate()->findOrFail($quotation->id);
            abort_unless($quotation->status === 'draft' && $quotation->approved_at, 422, 'Only an approved draft may be reopened.');
            abort_if($quotation->emailMessages()->where('status', 'queued')->exists(), 422, 'Wait for queued delivery before reopening.');
            $quotation->update(['approved_at' => null, 'approved_by' => null, 'requires_approval' => true]);
            Audit::record('quotation.reopened', $quotation);
        }, 3);

        return back()->with('success', 'Quotation reopened for changes. A new approval is required.');
    }

    private function authorizeDocument(Request $request, string $type): void
    {
        $permission = match ($type) {
            'quotation' => 'quotations.manage',
            'invoice' => 'invoices.manage',
            default => abort(404),
        };

        abort_unless($request->user()->can($permission), 403);
    }

    public function pdf(Request $request,string $type,int $id){$this->authorizeDocument($request,$type);$doc=$type==='quotation'?Quotation::with('items')->findOrFail($id):Invoice::with(['items','payments'])->findOrFail($id);return app(DocumentPdf::class)->render($doc,$type)->download($doc->number.'.pdf');}
    public function send(Request $request, string $type, int $id)
    {
        $this->authorizeDocument($request, $type);
        $data = $request->validate(['subject' => 'required|string|max:190', 'body' => 'required|string|max:10000']);

        DB::transaction(function () use ($request, $type, $id, $data) {
            $document = $type === 'quotation' ? Quotation::lockForUpdate()->findOrFail($id) : Invoice::lockForUpdate()->findOrFail($id);
            $requiresApproval = $type === 'quotation' ? $document->requires_approval : $document->billing_key;
            abort_if($requiresApproval && !$document->approved_at, 422, 'Approve the document before sending it.');
            abort_if($type === 'invoice' && $document->billing_key && !$document->issued_at, 422, 'Issue the invoice before sending it.');
            abort_if($document->total <= 0, 422, 'A zero-value document cannot be sent.');
            abort_if($type === 'quotation' && $document->expires_at->lt(today()), 422, 'This quotation has expired.');
            abort_if(in_array($document->status, ['accepted', 'rejected', 'expired', 'superseded', 'paid', 'void'], true), 422, 'This document can no longer be sent.');

            if ($document->emailMessages()->where('status', 'queued')->exists()) {
                return;
            }

            $message = $document->emailMessages()->create([
                ...$data,
                'user_id' => $request->user()->id,
                'to' => $document->customer_email,
                'status' => 'queued',
            ]);
            SendDocumentEmail::dispatch($message->id)->afterCommit();
            Audit::record('email.queued', $document, [], ['email_message_id' => $message->id]);
        }, 3);

        return back()->with('success', 'Email queued for delivery.');
    }

    private function syncPaymentStatus(Invoice $invoice): void {$paid=round((float)$invoice->payments()->whereNull('reversed_at')->sum('amount'),2);$wasIssued=$invoice->sent_at||in_array($invoice->status,['issued','sent','viewed','partially_paid','paid'])||$invoice->payments()->exists();$unpaidStatus=$invoice->status==='overdue'?'overdue':($wasIssued?($invoice->issued_at && !$invoice->sent_at?'issued':'sent'):'draft');$status=$paid<=0?$unpaidStatus:($paid>=(float)$invoice->total?'paid':'partially_paid');$invoice->update(['paid_amount'=>$paid,'status'=>$status]);}
}
