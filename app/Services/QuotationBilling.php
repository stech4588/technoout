<?php

namespace App\Services;

use App\Models\BusinessProfile;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Quotation;
use App\Models\QuotationFulfilment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuotationBilling
{
    public function lines(Quotation $quotation): array
    {
        $items = $quotation->items()->orderBy('id')->get();
        $fulfilled = QuotationFulfilment::whereIn('quotation_item_id', $items->modelKeys())
            ->selectRaw('quotation_item_id, SUM(quantity) AS quantity')
            ->groupBy('quotation_item_id')->pluck('quantity', 'quotation_item_id');
        $billed = InvoiceItem::whereIn('quotation_item_id', $items->modelKeys())
            ->whereHas('invoice', fn ($query) => $query->where('status', '!=', 'void'))
            ->selectRaw('quotation_item_id, SUM(quantity) AS quantity, SUM(total) AS subtotal, SUM(tax_amount) AS tax')
            ->groupBy('quotation_item_id')->get()->keyBy('quotation_item_id');

        return $items->mapWithKeys(function ($item) use ($fulfilled, $billed) {
            $prior = $billed->get($item->id);
            return [$item->id => [
                'id' => $item->id,
                'description' => $item->description,
                'product_id' => $item->product_id,
                'unit_price' => $item->unit_price,
                'tax_rate' => $item->tax_rate,
                'ordered' => (float) $item->quantity,
                'fulfilled' => (float) ($fulfilled[$item->id] ?? 0),
                'invoiced' => (float) ($prior?->quantity ?? 0),
                'billed_subtotal' => (float) ($prior?->subtotal ?? 0),
                'billed_tax' => (float) ($prior?->tax ?? 0),
            ]];
        })->all();
    }

    public function hasLegacyInvoice(Quotation $quotation): bool
    {
        return Invoice::where('quotation_id', $quotation->id)->whereNull('billing_key')->exists();
    }

    public function recordFulfilment(Quotation $quotation, array $data, int $userId): void
    {
        DB::transaction(function () use ($quotation, $data, $userId) {
            $quotation = $this->lockAccepted($quotation);
            $lines = $this->lines($quotation);

            // The quotation lock serializes all changes for every line in the batch.
            if (QuotationFulfilment::whereIn('quotation_item_id', array_keys($lines))->where('request_key', $data['request_key'])->exists()) {
                return;
            }

            foreach ($data['items'] as $submitted) {
                $line = $lines[$submitted['quotation_item_id']] ?? null;
                $quantity = (float) $submitted['quantity'];
                if (!$line || $quantity > round($line['ordered'] - $line['fulfilled'], 2)) {
                    throw ValidationException::withMessages(['items' => 'A delivery quantity exceeds the remaining quantity on this quotation.']);
                }

                QuotationFulfilment::create([
                    'quotation_item_id' => $line['id'],
                    'recorded_by' => $userId,
                    'request_key' => $data['request_key'],
                    'reference' => $data['reference'],
                    'quantity' => $quantity,
                ]);
            }

            Audit::record('quotation.fulfilment_recorded', $quotation, [], ['reference' => $data['reference'], 'items' => $data['items']]);
        }, 3);
    }

    public function createInvoice(Quotation $quotation, array $data, int $userId): Invoice
    {
        return DB::transaction(function () use ($quotation, $data, $userId) {
            $quotation = $this->lockAccepted($quotation);
            $previous = Invoice::where('quotation_id', $quotation->id)->where('billing_key', $data['request_key'])->first();
            if ($previous) {
                return $previous;
            }

            $lines = $this->lines($quotation);
            $items = [];
            $subtotal = 0;
            $tax = 0;

            foreach ($data['items'] as $submitted) {
                $line = $lines[$submitted['quotation_item_id']] ?? null;
                $quantity = (float) $submitted['quantity'];
                if (!$line || $quantity > round($line['fulfilled'] - $line['invoiced'], 2)) {
                    throw ValidationException::withMessages(['items' => 'An invoice quantity exceeds the delivered quantity still available to bill.']);
                }

                $lineSubtotal = round(($line['invoiced'] + $quantity) * $line['unit_price'], 2);
                $lineTax = round($lineSubtotal * $line['tax_rate'] / 100, 2);
                $partSubtotal = round(max(0, $lineSubtotal - $line['billed_subtotal']), 2);
                $partTax = round(max(0, $lineTax - $line['billed_tax']), 2);
                $subtotal += $partSubtotal;
                $tax += $partTax;
                $items[] = [
                    'quotation_item_id' => $line['id'],
                    'product_id' => $line['product_id'],
                    'description' => $line['description'],
                    'quantity' => $quantity,
                    'unit_price' => $line['unit_price'],
                    'tax_rate' => $line['tax_rate'],
                    'tax_amount' => $partTax,
                    'total' => $partSubtotal,
                ];
            }

            $prior = Invoice::where('quotation_id', $quotation->id)->where('status', '!=', 'void')
                ->selectRaw('SUM(subtotal) AS subtotal, SUM(discount) AS discount')->first();
            $discountDue = round(($prior->subtotal + $subtotal) / (float) $quotation->subtotal * (float) $quotation->discount, 2);
            $discount = round(min($subtotal, max(0, $discountDue - $prior->discount)), 2);
            $total = round($subtotal - $discount + $tax, 2);
            if ($total <= 0) {
                throw ValidationException::withMessages(['items' => 'Select quantities that produce a positive invoice total.']);
            }

            $profile = BusinessProfile::firstOrFail();
            $invoice = Invoice::create([
                'quotation_id' => $quotation->id,
                'branch_id' => $quotation->branch_id,
                'billing_key' => $data['request_key'],
                'prepared_by' => $userId,
                'number' => DocumentNumber::next('invoice', $profile->invoice_prefix),
                'customer_name' => $quotation->customer_name,
                'customer_company' => $quotation->customer_company,
                'customer_email' => $quotation->customer_email,
                'customer_phone' => $quotation->customer_phone,
                'issue_date' => today(),
                'due_date' => today()->addDays($profile->invoice_due_days),
                'subtotal' => round($subtotal, 2),
                'discount' => $discount,
                'tax' => round($tax, 2),
                'total' => $total,
                'currency' => $quotation->currency,
                'public_token' => Str::uuid(),
                'business_snapshot' => $quotation->business_snapshot,
                'terms' => $quotation->terms,
            ]);
            $invoice->items()->createMany($items);
            Audit::record('invoice.created', $invoice);

            return $invoice;
        }, 3);
    }

    private function lockAccepted(Quotation $quotation): Quotation
    {
        $quotation = Quotation::query()->lockForUpdate()->findOrFail($quotation->id);
        abort_unless($quotation->status === 'accepted', 422, 'Only accepted quotations can be billed.');
        abort_if($quotation->total <= 0 || $quotation->subtotal <= 0, 422, 'A zero-value quotation cannot be billed.');
        abort_if($this->hasLegacyInvoice($quotation), 422, 'An existing legacy invoice already covers this quotation.');

        return $quotation;
    }
}

