<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Branch, BusinessProfile, GoodsReceipt, GoodsReceiptItem, Product, PurchaseOrder, SupplierBill, Vendor, Warehouse};
use App\Services\{Audit, CompanyContext, CompanyLedger, DocumentNumber};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProcurementController extends Controller
{
    public function index()
    {
        $received = GoodsReceiptItem::query()
            ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
            ->join('warehouses', 'warehouses.id', '=', 'goods_receipts.warehouse_id')
            ->join('products', 'products.id', '=', 'goods_receipt_items.product_id')
            ->when(app(CompanyContext::class)->branchId(), fn ($query, $branch) => $query->where('warehouses.branch_id', $branch))
            ->select('warehouses.name as warehouse', 'products.name as product')
            ->selectRaw('SUM(goods_receipt_items.quantity) AS received')
            ->groupBy('warehouses.id', 'warehouses.name', 'products.id', 'products.name')
            ->orderBy('warehouse')->orderBy('product')->limit(100)->get();

        return Inertia::render('admin/procurement/index', [
            'orders' => PurchaseOrder::with(['vendor:id,name', 'warehouse:id,name'])->latest('id')->paginate(20),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'code', 'name']),
            'branches' => Branch::when(app(CompanyContext::class)->branchId(), fn ($query, $id) => $query->whereKey($id))
                ->orderBy('name')->get(['id', 'name', 'code']),
            'vendors' => Vendor::where('company_id', app(CompanyContext::class)->id())->where('is_active', true)
                ->orderBy('name')->get(['id', 'name']),
            'products' => Product::orderBy('name')->get(['id', 'name', 'sku']),
            'received' => $received,
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function addBranch(Request $request)
    {
        $branch = Branch::create($request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'alpha_dash:ascii', 'max:40',
                Rule::unique('branches', 'code')->where('company_id', $request->user()->company_id)],
        ]));
        Audit::record('branch.created', $branch);

        return back()->with('success', 'Branch created.');
    }

    public function addWarehouse(Request $request)
    {
        $warehouse = Warehouse::create($request->validate([
            'name' => ['required', 'string', 'max:120'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', $request->user()->company_id)],
            'code' => ['required', 'alpha_dash:ascii', 'max:40',
                Rule::unique('warehouses', 'code')->where('company_id', $request->user()->company_id)],
        ]));
        Audit::record('warehouse.created', $warehouse);

        return back()->with('success', 'Warehouse created.');
    }

    public function createOrder(Request $request)
    {
        $data = $request->validate([
            'vendor_id' => ['required', Rule::exists('vendors', 'id')->where('company_id', $request->user()->company_id)->where('is_active', true)],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $request->user()->company_id)],
            'request_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'distinct', Rule::exists('products', 'id')->where('company_id', $request->user()->company_id)],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000'],
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000000'],
        ]);

        $total = collect($data['items'])->sum(fn ($item) => round($item['quantity'] * $item['unit_cost'], 2));
        if ($total > 999999999999.99) {
            throw ValidationException::withMessages(['items' => 'The order total exceeds the supported amount.']);
        }

        $order = DB::transaction(function () use ($request, $data) {
            $request->user()->company()->lockForUpdate()->firstOrFail();
            $prior = PurchaseOrder::where('request_key', $data['request_key'])->first();
            if ($prior) {
                return $prior;
            }

            $order = PurchaseOrder::create([
                ...collect($data)->only('vendor_id', 'warehouse_id', 'request_key')->all(),
                'number' => DocumentNumber::next('purchase-order', 'PO'),
                'branch_id' => Warehouse::findOrFail($data['warehouse_id'])->branch_id,
                'prepared_by' => $request->user()->id,
                'currency' => BusinessProfile::firstOrFail()->currency,
            ]);
            foreach ($data['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $order->items()->create([
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                ]);
            }
            Audit::record('purchase_order.created', $order);

            return $order;
        }, 3);

        return to_route('admin.procurement.show', $order)->with('success', 'Purchase order drafted.');
    }

    public function show(PurchaseOrder $order)
    {
        $order->load(['vendor:id,name', 'warehouse:id,name', 'items', 'receipts.items', 'receipts.bill.payments']);
        $received = $order->receipts->flatMap->items->groupBy('purchase_order_item_id')->map->sum('quantity');

        return Inertia::render('admin/procurement/show', [
            'order' => $order,
            'received' => $received,
            'receiptKey' => (string) Str::uuid(),
            'paymentKey' => (string) Str::uuid(),
        ]);
    }

    public function approve(Request $request, PurchaseOrder $order)
    {
        DB::transaction(function () use ($request, $order) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            abort_if($order->prepared_by === $request->user()->id, 403, 'A different user must approve the purchase order.');
            if (!$order->approved_at) {
                $order->update(['approved_by' => $request->user()->id, 'approved_at' => now()]);
                Audit::record('purchase_order.approved', $order);
            }
        });

        return back()->with('success', 'Purchase order approved.');
    }

    public function receive(Request $request, PurchaseOrder $order)
    {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'reference' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000'],
        ]);

        DB::transaction(function () use ($order, $data) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            abort_unless($order->approved_at, 422, 'Approve the purchase order before receiving goods.');
            if ($order->receipts()->where('request_key', $data['request_key'])->exists()) {
                return;
            }

            $lines = $order->items()->get()->keyBy('id');
            $alreadyReceived = GoodsReceiptItem::whereIn('purchase_order_item_id', $lines->keys())
                ->selectRaw('purchase_order_item_id, SUM(quantity) as quantity')
                ->groupBy('purchase_order_item_id')->pluck('quantity', 'purchase_order_item_id');

            $receipt = $order->receipts()->create([
                'number' => DocumentNumber::next('goods-receipt', 'GRN'),
                'warehouse_id' => $order->warehouse_id,
                'branch_id' => $order->branch_id,
                'reference' => $data['reference'],
                'request_key' => $data['request_key'],
            ]);

            foreach ($data['items'] as $item) {
                $line = $lines->get($item['id']);
                if (!$line || (float) $item['quantity'] > round((float) $line->quantity - (float) ($alreadyReceived[$line->id] ?? 0), 2)) {
                    throw ValidationException::withMessages(['items' => 'A receipt line exceeds the outstanding purchase order quantity.']);
                }
                $receipt->items()->create([
                    'purchase_order_item_id' => $line->id,
                    'product_id' => $line->product_id,
                    'quantity' => $item['quantity'],
                    'unit_cost' => $line->unit_cost,
                ]);
            }
            Audit::record('goods_receipt.posted', $receipt);
        }, 3);

        return back()->with('success', 'Goods receipt recorded.');
    }

    public function bill(Request $request, GoodsReceipt $receipt)
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
            'total' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'due_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($receipt, $data) {
            $receipt = GoodsReceipt::lockForUpdate()->findOrFail($receipt->id);
            $order = $receipt->order()->lockForUpdate()->firstOrFail();
            if ($receipt->bill()->exists()) {
                throw ValidationException::withMessages(['reference' => 'This receipt has already been billed.']);
            }

            $expected = round($receipt->items()->get()->sum(fn ($item) => round($item->quantity * $item->unit_cost, 2)), 2);
            if ((float) $data['total'] !== $expected) {
                throw ValidationException::withMessages(['total' => 'Supplier net total differs from the received quantities at approved PO prices.']);
            }
            if (SupplierBill::withoutGlobalScope('branch')->where('vendor_id', $order->vendor_id)->where('reference', $data['reference'])->exists()) {
                throw ValidationException::withMessages(['reference' => 'This supplier invoice number has already been recorded.']);
            }

            $bill = $receipt->bill()->create([...$data, 'vendor_id' => $order->vendor_id, 'branch_id' => $receipt->branch_id]);
            app(CompanyLedger::class)->supplierBill($bill, $order->currency);
            Audit::record('supplier_bill.matched', $bill);
        }, 3);

        return back()->with('success', 'Supplier bill matched to the goods receipt.');
    }

    public function pay(Request $request, SupplierBill $bill)
    {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'reference' => ['required', 'string', 'max:120'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
        ]);

        DB::transaction(function () use ($bill, $data) {
            $bill = SupplierBill::lockForUpdate()->findOrFail($bill->id);
            if ($bill->payments()->where('request_key', $data['request_key'])->exists()) {
                return;
            }
            $balance = round((float) $bill->total - (float) $bill->payments()->sum('amount'), 2);
            if ((float) $data['amount'] > $balance) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds this supplier bill’s balance.']);
            }

            $payment = $bill->payments()->create($data);
            app(CompanyLedger::class)->supplierPayment($bill, $payment, $bill->receipt->order->currency);
            Audit::record('supplier_payment.recorded', $payment);
        }, 3);

        return back()->with('success', 'Supplier payment recorded.');
    }
}
