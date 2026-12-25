<?php

namespace Tests\Feature;

use App\Models\{BusinessProfile, Company, GoodsReceipt, Product, PurchaseOrder, SupplierBill, User, Vendor, Warehouse};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanyProcurementTest extends TestCase
{
    use RefreshDatabase;

    public function test_procurement_matches_receipts_and_payments_within_the_company(): void
    {
        $this->seed();
        $company = Company::create(['name' => 'Procurement client', 'slug' => 'procurement-client']);
        $other = Company::create(['name' => 'Other client', 'slug' => 'other-client']);
        BusinessProfile::create(['name' => $company->name, 'company_id' => $company->id]);
        $buyer = $this->admin($company);
        $approver = $this->admin($company);
        $outsider = $this->admin($other);
        $vendor = Vendor::create(['name' => 'Supplier A', 'code' => 'SUP-001', 'company_id' => $company->id, 'is_active' => true]);
        $foreign = Vendor::create(['name' => 'Other supplier', 'code' => 'SUP-001', 'company_id' => $other->id, 'is_active' => true]);
        $product = Product::create(['name' => 'Test item', 'slug' => 'test-po-item', 'company_id' => $company->id]);
        $base = '/admin/procurement';

        $this->actingAs($buyer)->post($base.'/warehouses', ['code' => 'CENTRAL', 'name' => 'Central warehouse'])->assertSessionHasNoErrors();
        $warehouse = Warehouse::where('company_id', $company->id)->firstOrFail();
        $data = [
            'vendor_id' => $vendor->id, 'warehouse_id' => $warehouse->id, 'request_key' => (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 20]],
        ];
        $this->post($base.'/orders', [...$data, 'vendor_id' => $foreign->id])->assertSessionHasErrors('vendor_id');
        $this->post($base.'/orders', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post($base.'/orders', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('purchase_orders', 1);
        $order = PurchaseOrder::firstOrFail();
        $path = $base.'/orders/'.$order->id;
        $item = $order->items()->firstOrFail();

        $this->actingAs($outsider)->get($path)->assertNotFound();
        $this->post($path.'/approve')->assertNotFound();
        $this->actingAs($buyer)->get($path)->assertInertia(fn (Assert $page) => $page->component('admin/procurement/show'));
        $this->post($path.'/approve')->assertForbidden();
        $receiptData = [
            'request_key' => (string) Str::uuid(), 'reference' => 'SUP-DC-01',
            'items' => [['id' => $item->id, 'quantity' => 4]],
        ];
        $this->post($path.'/receive', $receiptData)->assertUnprocessable();
        $this->actingAs($approver)->post($path.'/approve')->assertSessionHasNoErrors();
        $this->actingAs($buyer)->post($path.'/receive', $receiptData)->assertSessionHasNoErrors();
        $this->post($path.'/receive', $receiptData)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->post($path.'/receive', [
            ...$receiptData, 'request_key' => (string) Str::uuid(), 'items' => [['id' => $item->id, 'quantity' => 7]],
        ])->assertSessionHasErrors('items');

        $receipt = GoodsReceipt::firstOrFail();
        $billPath = $base.'/receipts/'.$receipt->id.'/bill';
        $this->post($billPath, ['reference' => 'SUP-INV-001', 'total' => 81])->assertSessionHasErrors('total');
        $this->post($billPath, ['reference' => 'SUP-INV-001', 'total' => 80])->assertSessionHasNoErrors();
        $bill = SupplierBill::firstOrFail();
        $payPath = $base.'/bills/'.$bill->id.'/payments';
        $payment = ['request_key' => (string) Str::uuid(), 'reference' => 'BANK-001', 'paid_at' => today()->toDateString(), 'amount' => 60];
        $purchaser = $company->users()->save(User::factory()->make(['is_active'=>true]));
        $purchaser->assignRole('Company Staff');
        $purchaser->givePermissionTo('purchase.manage');
        $this->actingAs($purchaser)->post($payPath, $payment)->assertForbidden();
        $this->assertDatabaseCount('supplier_payments', 0);
        $this->actingAs($outsider)->post($payPath, $payment)->assertNotFound();
        $this->actingAs($buyer)->post($payPath, $payment)->assertSessionHasNoErrors();
        $this->post($payPath, $payment)->assertSessionHasNoErrors();
        $this->post($payPath, [...$payment, 'request_key' => (string) Str::uuid(), 'amount' => 21])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('supplier_payments', 1);
        $this->assertDatabaseHas('supplier_payments', ['company_id' => $company->id, 'amount' => 60]);
        $this->assertDatabaseCount('journal_entries', 2);
        $this->assertSame((int) \App\Models\JournalLine::sum('debit_minor'), (int) \App\Models\JournalLine::sum('credit_minor'));
    }

    public function test_approved_rfq_compares_supplier_bids_and_can_be_awarded_once(): void
    {
        $this->seed();
        $company = Company::create(['name' => 'RFQ client', 'slug' => 'rfq-client']);
        BusinessProfile::create(['name' => $company->name, 'company_id' => $company->id]);
        $requester = $this->admin($company);
        $approver = $this->admin($company);
        $vendorA = Vendor::create(['name' => 'Vendor A', 'code' => 'A', 'company_id' => $company->id, 'is_active' => true]);
        $vendorB = Vendor::create(['name' => 'Vendor B', 'code' => 'B', 'company_id' => $company->id, 'is_active' => true]);
        $warehouse = Warehouse::create(['name' => 'Warehouse A', 'code' => 'A', 'company_id' => $company->id]);
        $product = Product::create(['name' => 'RFQ product', 'slug' => 'rfq-product', 'company_id' => $company->id]);
        $base = '/admin/procurement/requests';

        $this->actingAs($requester)->post($base, [
            'subject' => 'Bulk purchase', 'warehouse_id' => $warehouse->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $rfq = \App\Models\PurchaseRequest::firstOrFail();
        $path = $base.'/'.$rfq->id;
        $this->post($path.'/approve')->assertForbidden();
        $this->actingAs($approver)->post($path.'/approve')->assertSessionHasNoErrors();
        $this->actingAs($requester)->post($path.'/bids', [
            'vendor_id' => $vendorA->id, 'reference' => 'A-101', 'lead_days' => 2, 'prices' => [$product->id => 30],
        ])->assertSessionHasNoErrors();
        $this->post($path.'/bids', [
            'vendor_id' => $vendorB->id, 'reference' => 'B-101', 'lead_days' => 6, 'prices' => [$product->id => 20],
        ])->assertSessionHasNoErrors();
        $this->get($path)->assertInertia(fn (Assert $page) => $page
            ->has('rfq.bids', 2)->where('rfq.bids.0.reference', 'B-101')->where('rfq.bids.0.total', '100.00'));

        $chosen = $rfq->bids()->where('vendor_id', $vendorA->id)->firstOrFail();
        $this->actingAs($approver)->post($path.'/award', ['bid_id' => $chosen->id])->assertRedirect();
        $order = PurchaseOrder::findOrFail($rfq->fresh()->purchase_order_id);
        $this->assertSame($vendorA->id, $order->vendor_id);
        $this->assertNull($order->approved_at);
        $this->assertSame(30.0, (float) $order->items()->firstOrFail()->unit_cost);
        $this->post($path.'/award', ['bid_id' => $chosen->id])->assertUnprocessable();
        $this->assertDatabaseCount('purchase_orders', 1);
    }

    private function admin(Company $company): User
    {
        $user = $company->users()->save(User::factory()->make(['is_active' => true]));
        $user->assignRole('Company Admin');

        return $user;
    }
}
