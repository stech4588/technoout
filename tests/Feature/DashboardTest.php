<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_are_sent_to_the_admin_dashboard()
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/dashboard')->assertRedirect('/admin');
    }

    public function test_overview_is_read_only_and_counts_partial_receipts_without_reversals(): void
    {
        $this->seed();
        $admin = User::role('Super Admin')->firstOrFail();
        $invoice = \App\Models\Invoice::create([
            'company_id' => $admin->company_id, 'number' => 'QA-109', 'customer_name' => 'Buyer',
            'customer_email' => 'buyer@example.test', 'issue_date' => today()->subWeek(),
            'due_date' => today()->subDay(), 'status' => 'partially_paid', 'total' => 100, 'paid_amount' => 25,
            'currency' => 'PKR', 'public_token' => \Illuminate\Support\Str::uuid(), 'business_snapshot' => [],
        ]);
        foreach ([null, now()] as $reversal) {
            $invoice->payments()->create(['company_id' => $admin->company_id, 'paid_at' => today(), 'amount' => 25, 'method' => 'cash', 'reversed_at' => $reversal]);
        }
        $this->actingAs($admin)->get('/admin')->assertOk()->assertInertia(fn ($page) => $page
            ->where('report.overdue', 1)->where('report.received', 25)->where('report.receivables', 75));
        $this->assertSame('partially_paid', $invoice->fresh()->status);
        $support = User::factory()->create(['is_active'=>true])->assignRole('Support');
        $this->actingAs($support)->get('/admin')->assertOk()->assertInertia(fn ($page) => $page
            ->missing('report.received')->missing('report.receivables')->where('invoices', null));
    }
}
