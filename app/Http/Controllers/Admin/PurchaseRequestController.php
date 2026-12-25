<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{BusinessProfile, Product, PurchaseOrder, PurchaseRequest, Vendor, Warehouse};
use App\Services\{Audit, CompanyContext, DocumentNumber};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PurchaseRequestController extends Controller
{
    public function index()
    {
        return Inertia::render('admin/procurement/requests', [
            'requests' => PurchaseRequest::withCount('bids')->latest('id')->paginate(20),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'products' => Product::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $companyId = $request->user()->company_id;
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $companyId)],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'distinct', Rule::exists('products', 'id')->where('company_id', $companyId)],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000'],
        ]);

        $rfq = DB::transaction(function () use ($request, $data) {
            $products = Product::whereKey(array_column($data['items'], 'product_id'))->get()->keyBy('id');
            $rfq = PurchaseRequest::create([
                'subject' => $data['subject'],
                'warehouse_id' => $data['warehouse_id'],
                'branch_id' => Warehouse::findOrFail($data['warehouse_id'])->branch_id,
                'requested_by' => $request->user()->id,
                'number' => DocumentNumber::next('purchase-request', 'RFQ'),
                'currency' => BusinessProfile::firstOrFail()->currency,
                'requested_items' => array_map(fn ($item) => [
                    'product_id' => (int) $item['product_id'],
                    'description' => $products->get($item['product_id'])?->name
                        ?? throw ValidationException::withMessages(['items' => 'A requested item is unavailable.']),
                    'quantity' => (float) $item['quantity'],
                ], $data['items']),
            ]);
            Audit::record('purchase_request.created', $rfq);

            return $rfq;
        }, 3);

        return to_route('admin.procurement.requests.show', $rfq)->with('success', 'Purchase request drafted.');
    }

    public function show(PurchaseRequest $rfq)
    {
        return Inertia::render('admin/procurement/request', [
            'rfq' => $rfq->load(['bids' => fn ($query) => $query->orderBy('total')->with('vendor:id,name')]),
            'vendors' => Vendor::where('company_id', app(CompanyContext::class)->id())->where('is_active', true)
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function approve(Request $request, PurchaseRequest $rfq)
    {
        DB::transaction(function () use ($request, $rfq) {
            $rfq = PurchaseRequest::lockForUpdate()->findOrFail($rfq->id);
            abort_if($rfq->requested_by === $request->user()->id, 403, 'A different user must approve the purchase request.');
            if (!$rfq->approved_at) {
                $rfq->update(['approved_at' => now(), 'approved_by' => $request->user()->id]);
                Audit::record('purchase_request.approved', $rfq);
            }
        });

        return back()->with('success', 'Purchase request approved.');
    }

    public function bid(Request $request, PurchaseRequest $rfq)
    {
        $data = $request->validate([
            'vendor_id' => ['required', Rule::exists('vendors', 'id')->where('company_id', $request->user()->company_id)->where('is_active', true)],
            'reference' => ['required', 'string', 'max:100'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'lead_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'prices' => ['required', 'array', 'min:1', 'max:100'],
            'prices.*' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000000'],
        ]);

        DB::transaction(function () use ($rfq, $data) {
            $rfq = PurchaseRequest::lockForUpdate()->findOrFail($rfq->id);
            abort_unless($rfq->approved_at && !$rfq->purchase_order_id, 422, 'Supplier bids require an approved request that has not been awarded.');

            $items = [];
            $total = 0;
            foreach ($rfq->requested_items as $item) {
                $cost = $data['prices'][$item['product_id']] ?? null;
                if ($cost === null) {
                    throw ValidationException::withMessages(['prices' => 'Enter a unit cost for each requested item.']);
                }
                $items[] = [...$item, 'unit_cost' => (float) $cost];
                $total += round($item['quantity'] * (float) $cost, 2);
            }
            if (count($data['prices']) !== count($items) || $total > 999999999999.99) {
                throw ValidationException::withMessages(['prices' => 'The bid must cover exactly the requested items and fit the order total limit.']);
            }

            $bid = $rfq->bids()->firstOrNew(['vendor_id' => $data['vendor_id']]);
            $before = $bid->getOriginal();
            $bid->fill([...collect($data)->only('reference', 'valid_until', 'lead_days')->all(), 'priced_items' => $items, 'total' => round($total, 2)])->save();
            Audit::record('purchase_request.bid_recorded', $bid, $before, $bid->only('reference', 'priced_items', 'total'));
        }, 3);

        return back()->with('success', 'Supplier bid recorded.');
    }

    public function award(Request $request, PurchaseRequest $rfq)
    {
        $data = $request->validate(['bid_id' => ['required', 'integer']]);
        $order = DB::transaction(function () use ($request, $rfq, $data) {
            $rfq = PurchaseRequest::lockForUpdate()->findOrFail($rfq->id);
            abort_unless($rfq->approved_at && !$rfq->purchase_order_id, 422, 'Only an approved request can be awarded once.');
            $bid = $rfq->bids()->with('vendor')->findOrFail($data['bid_id']);
            abort_if(!$bid->vendor?->is_active || ($bid->valid_until && $bid->valid_until->lt(today())), 422, 'The bid or supplier is inactive.');
            $order = PurchaseOrder::create([
                'number' => DocumentNumber::next('purchase-order', 'PO'),
                'currency' => $rfq->currency,
                'vendor_id' => $bid->vendor_id,
                'warehouse_id' => $rfq->warehouse_id,
                'branch_id' => $rfq->branch_id,
                'prepared_by' => $request->user()->id,
                'request_key' => (string) Str::uuid(),
            ]);
            foreach ($bid->priced_items as $item) {
                Product::findOrFail($item['product_id']);
                $order->items()->create($item);
            }
            $rfq->update(['purchase_order_id' => $order->id]);
            Audit::record('purchase_request.awarded', $rfq, [], ['bid_id' => $bid->id, 'purchase_order_id' => $order->id]);

            return $order;
        }, 3);

        return to_route('admin.procurement.show', $order)->with('success', 'Bid copied to a draft purchase order.');
    }
}
