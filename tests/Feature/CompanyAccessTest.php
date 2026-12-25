<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanyAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_platform_admin_provisions_an_invited_company_admin(): void
    {
        Notification::fake();
        $owner = User::where('email', 'admin@technoout.pk')->firstOrFail();

        $this->actingAs($owner)->get('/admin/companies')->assertOk();
        $this->post('/admin/companies', [
            'name' => 'Company A',
            'slug' => 'company-a',
            'admin_name' => 'Client Administrator',
            'email' => 'admin-a@example.test',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $admin = User::where('email', 'admin-a@example.test')->firstOrFail();
        $this->assertSame('company-a', $admin->company->slug);
        $this->assertTrue($admin->hasRole('Company Admin'));
        $this->assertFalse($admin->hasRole('Super Admin'));
        $this->assertFalse($admin->hasVerifiedEmail());
        Notification::assertSentTo($admin, ResetPassword::class);

        $this->actingAs($admin)->get('/admin')->assertRedirect('/verify-email');
        $token = Notification::sent($admin, ResetPassword::class)->first()->token;
        $this->post('/logout')->assertRedirect(route('login'));
        $this->post('/reset-password', [
            'email' => $admin->email,
            'token' => $token,
            'password' => 'Company-A-test-password',
            'password_confirmation' => 'Company-A-test-password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));
        $this->post('/login', ['email' => $admin->email, 'password' => 'Company-A-test-password'])
            ->assertSessionHasNoErrors();
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->component('admin/companies/dashboard')->where('company.name', 'Company A')->where('vendorCount', 0));
    }

    public function test_client_users_cannot_reach_other_companies_or_unscoped_modules(): void
    {
        Notification::fake();
        $first = Company::create(['name' => 'Company A', 'slug' => 'company-a']);
        $second = Company::create(['name' => 'Company B', 'slug' => 'company-b']);
        $admin = $this->companyAdmin($first);
        $otherAdmin = $this->companyAdmin($second);
        $otherStaff = $second->users()->save(User::factory()->make(['is_active' => true]));
        $otherStaff->assignRole('Company Staff');

        $otherVendor = Vendor::create(['company_id' => $second->id, 'code' => 'SUP-001', 'name' => 'Company B Supplier']);

        $this->actingAs($admin)->post('/admin/vendors', [
            'code' => 'SUP-001', 'name' => 'Company A Supplier', 'company_id' => $second->id, 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('vendors', ['company_id' => $first->id, 'name' => 'Company A Supplier']);
        $this->get('/admin/vendors')->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)->where('records.data.0.name', 'Company A Supplier'));
        $this->get("/admin/vendors/{$otherVendor->id}/edit")->assertNotFound();
        $this->put("/admin/vendors/{$otherVendor->id}", ['code' => 'SUP-001', 'name' => 'Changed'])->assertNotFound();
        $this->get('/admin/invoices')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
        $this->get('/admin/invoices/98765/edit')->assertNotFound();
        $this->get('/admin/documents/invoice/98765/pdf')->assertNotFound();
        $this->get('/admin/companies')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->patch("/admin/company/team/{$otherStaff->id}", ['is_active' => false, 'can_manage_vendors' => false])->assertNotFound();

        $this->post('/admin/company/team', [
            'name' => 'Staff A', 'email' => 'staff-a@example.test', 'can_manage_vendors' => false, 'role' => 'Super Admin',
        ])->assertSessionHasNoErrors();
        $staff = User::where('email', 'staff-a@example.test')->firstOrFail();
        $this->assertSame($first->id, $staff->company_id);
        $this->assertTrue($staff->hasRole('Company Staff'));
        $this->assertFalse($staff->hasRole('Super Admin'));
        Notification::assertSentTo($staff, ResetPassword::class);
        $staff->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($staff)->get('/admin/vendors')->assertForbidden();
        $this->get('/admin/company/team')->assertForbidden();
        $this->actingAs($admin)->patch("/admin/company/team/{$staff->id}", ['is_active' => true, 'can_manage_vendors' => true])
            ->assertSessionHasNoErrors();
        $this->actingAs($staff->fresh())->get('/admin/vendors')->assertOk();

        $this->actingAs($otherAdmin)->get('/admin/vendors')->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)->where('records.data.0.name', 'Company B Supplier'));
    }

    public function test_customer_directory_isolated_from_other_clients_and_public_intake(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $a = Company::create(['name' => 'Company A', 'slug' => 'company-a']);
        $b = Company::create(['name' => 'Company B', 'slug' => 'company-b']);
        $admin = $this->companyAdmin($a);
        $other = $this->companyAdmin($b);
        $email = 'shared-buyer@example.test';

        $this->actingAs($admin)->post('/admin/customers', ['name' => 'Buyer A', 'email' => $email])->assertSessionHasNoErrors();
        $this->actingAs($other)->post('/admin/customers', ['name' => 'Buyer B', 'email' => $email])->assertSessionHasNoErrors();
        $buyerB = \App\Models\Customer::where('company_id', $b->id)->firstOrFail();
        $this->actingAs($admin)->get("/admin/customers/{$buyerB->id}/edit")->assertNotFound();
        $this->get('/admin/customers')->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)->where('records.data.0.name', 'Buyer A'));
        $this->post('/contact', [
            'type' => 'general', 'name' => 'Website Buyer', 'email' => $email,
            'phone' => '+92 300 1234567', 'subject' => 'Website request', 'message' => 'Contact from the public site.',
        ])->assertSessionHasNoErrors();
        $primary = Company::where('slug', Company::PRIMARY_SLUG)->firstOrFail();
        $this->assertDatabaseHas('customers', ['company_id' => $primary->id, 'email' => $email, 'name' => 'Website Buyer']);
        $this->assertDatabaseHas('customers', ['company_id' => $a->id, 'email' => $email, 'name' => 'Buyer A']);
        $this->assertDatabaseHas('customers', ['company_id' => $b->id, 'email' => $email, 'name' => 'Buyer B']);
    }

    public function test_company_sales_documents_and_public_links_remain_in_the_owning_workspace(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $a = Company::create(['name' => 'Company A', 'slug' => 'sales-a']);
        $b = Company::create(['name' => 'Company B', 'slug' => 'sales-b']);
        \App\Models\BusinessProfile::create(['name' => 'Company A', 'company_id' => $a->id]);
        $preparer = $this->companyAdmin($a);
        $approver = $this->companyAdmin($a);
        $outsider = $this->companyAdmin($b);

        $this->actingAs($preparer)->post('/admin/inquiries', [
            'type' => 'quote', 'name' => 'Client buyer', 'email' => 'client-buyer@example.test', 'message' => 'Two units', 'status' => 'new',
        ])->assertSessionHasNoErrors();
        $inquiry = \App\Models\Inquiry::where('company_id', $a->id)->firstOrFail();
        $this->post("/admin/inquiries/{$inquiry->id}/quotation")->assertRedirect();
        $quote = \App\Models\Quotation::where('company_id', $a->id)->firstOrFail();
        $this->put("/admin/quotations/{$quote->id}/details", [
            'customer_name' => 'Client buyer', 'customer_email' => 'client-buyer@example.test',
            'expires_at' => today()->addWeek()->toDateString(), 'items' => [['description' => 'Installation', 'quantity' => 2, 'unit_price' => 100]],
        ])->assertSessionHasNoErrors();
        $message = ['subject' => 'Quote ready', 'body' => 'Please review'];
        $this->post("/admin/documents/quotation/{$quote->id}/send", $message)->assertUnprocessable();
        $this->post("/admin/quotations/{$quote->id}/approve")->assertForbidden();
        $this->actingAs($outsider)->get("/admin/quotations/{$quote->id}/edit")->assertNotFound();
        $this->post("/admin/quotations/{$quote->id}/approve")->assertNotFound();
        $this->get("/admin/documents/quotation/{$quote->id}/pdf")->assertNotFound();
        $this->get("/documents/quotation/{$quote->public_token}")->assertNotFound();

        $this->actingAs($approver)->post("/admin/quotations/{$quote->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($preparer)->post("/admin/documents/quotation/{$quote->id}/send", $message)->assertSessionHasNoErrors();
        $outbound = \App\Models\EmailMessage::where('company_id', $a->id)->firstOrFail();
        (new \App\Jobs\SendDocumentEmail($outbound->id))->handle(app(\App\Services\CompanyContext::class));
        $this->assertSame('sent', $quote->fresh()->status);
        $this->actingAs($outsider)->get("/documents/quotation/{$quote->public_token}")
            ->assertInertia(fn (Assert $page) => $page->where('documentCompany', 'Company A')->missing('document.company_id'));
        $this->post("/documents/quotation/{$quote->public_token}/respond", ['decision' => 'accepted'])->assertSessionHasNoErrors();

        $this->actingAs($preparer);
        $items = [['quotation_item_id' => $quote->items()->firstOrFail()->id, 'quantity' => 1]];
        $this->post("/admin/quotations/{$quote->id}/fulfilments", [
            'items' => $items, 'reference' => 'Client delivery', 'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->post("/admin/quotations/{$quote->id}/invoice", [
            'items' => $items, 'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertSessionHasNoErrors();
        $invoice = \App\Models\Invoice::where('company_id', $a->id)->firstOrFail();
        $this->assertSame('100.00', $invoice->total);
        $review = $a->users()->save(User::factory()->make(['is_active'=>true]));
        $review->assignRole('Company Staff');
        $review->givePermissionTo(['quotations.manage','quotations.approve','invoices.manage','invoices.approve','purchase.approve']);
        $this->actingAs($review)->get("/admin/invoices/{$invoice->id}/edit")->assertOk();
        $this->post("/admin/invoices/{$invoice->id}/issue")->assertForbidden();
        $this->post("/admin/invoices/{$invoice->id}/void", ['reason'=>'Review only'])->assertForbidden();
        $this->post("/admin/quotations/{$quote->id}/reopen")->assertForbidden();
        $this->get('/admin/invoices/billable')->assertForbidden();
        $billing = $a->users()->save(User::factory()->make(['is_active'=>true]));
        $billing->assignRole('Company Staff');
        $billing->givePermissionTo(['invoices.manage','payments.manage','emails.manage']);
        $this->actingAs($billing)->get('/admin/quotations')->assertForbidden();
        $this->get('/admin/invoices/billable')->assertInertia(fn (Assert $page) => $page
            ->has('quotes.data',1)->where('quotes.data.0.id',$quote->id)->missing('quotes.data.0.public_token'));
        $this->actingAs($outsider)->get('/admin/invoices/billable')->assertInertia(fn (Assert $page) => $page->has('quotes.data',0));
        $this->actingAs($outsider)->post("/admin/invoices/{$invoice->id}/payments", [
            'amount' => 100, 'paid_at' => today()->toDateString(), 'method' => 'cash',
        ])->assertNotFound();
        $this->get("/admin/documents/invoice/{$invoice->id}/pdf")->assertNotFound();
        $this->actingAs($approver)->post("/admin/invoices/{$invoice->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($preparer)->post("/admin/invoices/{$invoice->id}/issue")->assertSessionHasNoErrors();
        $this->post("/admin/invoices/{$invoice->id}/issue")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('journal_entries', 1);
        $this->post("/admin/documents/invoice/{$invoice->id}/send", $message)->assertSessionHasNoErrors();
        $outbound = \App\Models\EmailMessage::where('company_id', $a->id)->latest('id')->firstOrFail();
        (new \App\Jobs\SendDocumentEmail($outbound->id))->handle(app(\App\Services\CompanyContext::class));
        $request = ['request_key'=>(string) \Illuminate\Support\Str::uuid(), 'amount'=>100,'paid_at'=>today()->toDateString(),'method'=>'cash'];
        $this->post("/admin/invoices/{$invoice->id}/payments", $request)->assertSessionHasNoErrors();
        $this->post("/admin/invoices/{$invoice->id}/payments", $request)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', ['company_id' => $a->id, 'invoice_id' => $invoice->id, 'amount' => 100]);
        $this->assertDatabaseCount('journal_entries', 2);
        $this->actingAs($outsider)->get('/admin/ledger')->assertInertia(fn (Assert $page) => $page->has('balances', 0));
        $this->actingAs($preparer)->get('/admin/ledger')->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 2)->has('balances', 3));
        $this->assertSame((int) \App\Models\JournalLine::sum('debit_minor'), (int) \App\Models\JournalLine::sum('credit_minor'));

        $payment = $invoice->payments()->sole();
        $reason = ['reason' => 'Incorrect allocation'];
        $this->post("/admin/invoices/{$invoice->id}/void", $reason)->assertUnprocessable();
        $this->post("/admin/payments/{$payment->id}/reverse", $reason)->assertSessionHasNoErrors();
        $this->post("/admin/payments/{$payment->id}/reverse", $reason)->assertUnprocessable();
        $this->post("/admin/invoices/{$invoice->id}/void", $reason)->assertSessionHasNoErrors();
        $this->post("/admin/invoices/{$invoice->id}/void", $reason)->assertUnprocessable();
        $this->assertSame('void', $invoice->fresh()->status);
        $this->assertDatabaseCount('journal_entries', 4);
        foreach (\App\Models\JournalLine::get()->groupBy('account') as $lines) {
            $this->assertSame($lines->sum('debit_minor'), $lines->sum('credit_minor'));
        }
        $this->get("/admin/quotations/{$quote->id}/billing")->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.invoiced', 0)->where('lines.0.fulfilled', 1));

    }

    public function test_branch_staff_only_access_their_warehouses_and_sales_documents(): void
    {
        $company = Company::create(['name' => 'Branched client', 'slug' => 'branched-client']);
        $main = \App\Models\Branch::mainId($company->id);
        $other = \App\Models\Branch::create(['company_id' => $company->id, 'code' => 'NORTH', 'name' => 'North Branch']);
        $staff = $company->users()->save(User::factory()->make(['is_active' => true]));
        $staff->forceFill(['branch_id' => $main])->save();
        $staff->assignRole('Company Staff');
        $staff->givePermissionTo(['invoices.manage', 'purchase.manage']);
        $otherWarehouse = \App\Models\Warehouse::create([
            'company_id' => $company->id, 'branch_id' => $other->id, 'code' => 'NORTH-WH', 'name' => 'Other branch warehouse',
        ]);
        $data = [
            'company_id' => $company->id, 'customer_name' => 'Buyer', 'customer_email' => 'warehouse@example.test',
            'issue_date' => today(), 'due_date' => today()->addDay(), 'currency' => 'PKR',
        ];
        $home = \App\Models\Invoice::create([...$data, 'branch_id' => $main, 'number' => 'BRANCH-01', 'public_token' => \Illuminate\Support\Str::uuid()]);
        $away = \App\Models\Invoice::create([...$data, 'branch_id' => $other->id, 'number' => 'BRANCH-02', 'public_token' => \Illuminate\Support\Str::uuid()]);

        $this->actingAs($staff)->get('/admin/invoices')->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)->where('records.data.0.number', $home->number));
        $this->get("/admin/invoices/{$away->id}/edit")->assertNotFound();
        $this->get("/admin/documents/invoice/{$away->id}/pdf")->assertNotFound();
        $this->get('/admin/procurement')->assertInertia(fn (Assert $page) => $page->has('warehouses', 0));
        $this->post('/admin/procurement/warehouses', ['code' => 'ATTEMPT', 'name' => 'Invalid warehouse', 'branch_id' => $otherWarehouse->branch_id])
            ->assertForbidden();
        $this->post('/admin/procurement/warehouses', ['code' => 'MAIN-WH', 'name' => 'Main warehouse'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('warehouses', ['company_id' => $company->id, 'branch_id' => $main, 'code' => 'MAIN-WH']);
    }

    public function test_suspending_company_blocks_its_users(): void
    {
        $company = Company::create(['name' => 'Client', 'slug' => 'client']);
        $client = $this->companyAdmin($company);
        $platform = User::where('email', 'admin@technoout.pk')->firstOrFail();

        $this->actingAs($platform)->patch("/admin/companies/{$company->id}/status", ['is_active' => false])->assertRedirect();
        $this->actingAs($client)->get('/admin')->assertForbidden();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->post('/login', ['email' => $client->email, 'password' => 'test-client-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    private function companyAdmin(Company $company): User
    {
        $user = $company->users()->save(User::factory()->make(['is_active' => true, 'password' => 'test-client-password']));
        $user->assignRole('Company Admin');
        $user->givePermissionTo('vendors.manage');

        return $user;
    }
}
