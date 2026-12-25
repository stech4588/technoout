<?php

namespace App\Services;

use App\Models\{Invoice, JournalEntry, Payment, SupplierBill, SupplierPayment};
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CompanyLedger
{
    public const ACCOUNTS = [
        'cash' => 'Cash on hand',
        'bank' => 'Bank',
        'clearing' => 'Payments clearing',
        'receivables' => 'Accounts receivable',
        'inventory_receipts' => 'Inventory purchases',
        'payables' => 'Accounts payable',
        'sales_tax' => 'Sales tax payable',
        'revenue' => 'Sales revenue',
    ];

    public function sale(Invoice $invoice): void
    {
        $tax = $this->minor($invoice->tax);
        $total = $this->minor($invoice->total);
        $this->post('sales_invoice', $invoice->id, 'issue', $invoice->number, $invoice->currency, now()->toDateString(), [
            $this->line('receivables', $total),
            $this->line('revenue', 0, $total - $tax),
            $this->line('sales_tax', 0, $tax),
        ]);
    }

    public function customerPayment(Invoice $invoice, Payment $payment): void
    {
        if (!$invoice->issued_at) {
            return;
        }
        $amount = $this->minor($payment->amount);
        $cash = match ($payment->method) {
            'cash' => 'cash',
            'bank' => 'bank',
            default => 'clearing',
        };

        $this->post('customer_payment', $payment->id, 'record', $invoice->number, $invoice->currency,
            $payment->paid_at->toDateString(), [$this->line($cash, $amount), $this->line('receivables', 0, $amount)]);
    }

    public function supplierBill(SupplierBill $bill, string $currency): void
    {
        $amount = $this->minor($bill->total);
        $this->post('supplier_bill', $bill->id, 'match', $bill->reference, $currency,
            now()->toDateString(), [$this->line('inventory_receipts', $amount), $this->line('payables', 0, $amount)]);
    }

    public function supplierPayment(SupplierBill $bill, SupplierPayment $payment, string $currency): void
    {
        $amount = $this->minor($payment->amount);
        $this->post('supplier_payment', $payment->id, 'record', $payment->reference, $currency,
            (string) $payment->paid_at, [$this->line('payables', $amount), $this->line('clearing', 0, $amount)]);
    }

    public function reverse(string $sourceType, int $sourceId, string $event): void
    {
        $original = JournalEntry::with('lines')->where([
            'source_type' => $sourceType, 'source_id' => $sourceId, 'event' => $event,
        ])->first();

        if (!$original) {
            return;
        }

        $this->post($sourceType, $sourceId, 'reverse', $original->reference, $original->currency, now()->toDateString(),
            $original->lines->map(fn ($line) => $this->line($line->account, $line->credit_minor, $line->debit_minor))->all());
    }

    private function post(string $sourceType, int $sourceId, string $event, string $reference, string $currency, string $date, array $lines): void
    {
        $companyId = app(CompanyContext::class)->id();
        throw_unless($companyId && DB::transactionLevel() > 0, RuntimeException::class, 'Journal posting requires a company transaction.');

        $debit = array_sum(array_column($lines, 'debit_minor'));
        $credit = array_sum(array_column($lines, 'credit_minor'));
        throw_if($debit <= 0 || $debit !== $credit, RuntimeException::class, 'Journal entry must balance.');

        $key = ['company_id' => $companyId, 'source_type' => $sourceType, 'source_id' => $sourceId, 'event' => $event];
        if (JournalEntry::where($key)->exists()) {
            return;
        }

        $entry = JournalEntry::create([...$key, 'reference' => $reference, 'currency' => $currency, 'posting_date' => $date]);
        $entry->lines()->createMany(array_filter($lines, fn ($line) => $line['debit_minor'] || $line['credit_minor']));
    }

    private function line(string $account, int $debit = 0, int $credit = 0): array
    {
        throw_if($debit < 0 || $credit < 0, RuntimeException::class, 'Journal line amounts must be positive.');
        return ['account' => $account, 'debit_minor' => $debit, 'credit_minor' => $credit];
    }

    private function minor(string|int|float $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
