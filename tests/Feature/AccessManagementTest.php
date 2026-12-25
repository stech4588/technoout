<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccessManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Notification::fake();
    }

    public function test_safe_role_selection_grants_and_revocation(): void
    {
        $admin = User::role('Super Admin')->firstOrFail();
        $this->actingAs($admin)->get('/admin/users/create')->assertOk();
        $this->get('/admin/access/roles')->assertOk();
        $this->get('/admin/access/activity')->assertOk();
        $data = ['name' => 'Test reader', 'email' => 'reader@example.test', 'is_active' => true];
        $this->post('/admin/users', $data)->assertSessionHasErrors('role');
        $this->put('/admin/users/'.$admin->id, ['name' => 'X', 'role' => 'Sales', 'email' => $admin->email, 'is_active' => false])->assertForbidden();
        $this->post('/admin/access/roles', ['name' => 'Reader', 'grants' => ['products.edit']])->assertSessionHasErrors('grants');
        $this->post('/admin/access/roles', ['name' => 'Reader', 'grants' => ['products.view', 'products.export']])->assertSessionHasNoErrors();
        $role = AccessRole::sole();
        $this->post('/admin/users', $data + ['role' => 'custom:'.$role->id])->assertSessionHasNoErrors()->assertRedirect('/admin/users');
        $user = User::whereEmail($data['email'])->firstOrFail();
        Notification::assertSentTo($user, ResetPassword::class);
        $user->markEmailAsVerified();
        $this->delete('/admin/access/roles/'.$role->id)->assertSessionHasErrors('name');
        $this->actingAs($user)->get('/admin')->assertOk();
        $this->get('/admin/products')->assertOk();
        $this->get('/admin/products/export')->assertDownload();
        foreach (['products/create', 'products/print', 'categories', 'users', 'access/roles', 'access/activity', 'companies'] as $path) {
            $this->get('/admin/'.$path)->assertForbidden();
        }
        $this->post('/admin/products', [])->assertForbidden();
        $this->delete('/admin/products/1')->assertForbidden();
        $this->actingAs($admin)->put('/admin/access/roles/'.$role->id, ['name' => 'Reader', 'grants' => ['categories.view']])->assertSessionHasNoErrors();
        $this->actingAs($user->fresh())->get('/admin/products')->assertForbidden();
        $this->get('/admin/categories')->assertOk();
        $this->actingAs($admin)->put('/admin/users/'.$user->id, $data + ['role' => 'Support'])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->hasRole('Support'));
        $this->delete('/admin/access/roles/'.$role->id)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('access_roles', 0);
    }

    public function test_super_admin_can_edit_and_delete_internal_users(): void
    {
        $admin = User::role('Super Admin')->firstOrFail();
        $user = User::factory()->create();
        $user->assignRole('Sales');

        $this->actingAs($admin)->get('/admin/users/'.$user->id.'/edit')->assertOk();
        $this->put('/admin/users/'.$user->id, [
            'name' => 'Updated user',
            'email' => 'new-account@example.test',
            'role' => 'Support',
            'is_active' => true,
        ])->assertSessionHasNoErrors();
        $updated = $user->fresh();
        $this->assertNull($updated->email_verified_at);
        $this->assertTrue($updated->hasRole('Support'));
        Notification::assertSentTo($updated, ResetPassword::class);

        $this->delete('/admin/users/'.$admin->id)->assertForbidden();
        $updated->markEmailAsVerified();
        $this->actingAs($updated)->delete('/admin/users/'.$user->id)->assertForbidden();
        $this->actingAs($admin)->delete('/admin/users/'.$user->id)->assertRedirect('/admin/users');
        $this->assertSoftDeleted($updated);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $updated->email]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'access.user_deleted', 'subject_id' => $user->id]);
        $this->get('/admin/users/'.$user->id.'/edit')->assertNotFound();
    }

    public function test_company_staff_cannot_inherit_other_tenant_or_management_rights(): void
    {
        $admin = User::role('Super Admin')->firstOrFail();
        $this->actingAs($admin)->post('/admin/companies', ['name' => 'West', 'slug' => 'west', 'admin_name' => 'Test Admin', 'email' => 'owner@example.test'])->assertSessionHasNoErrors();
        $owner = User::whereEmail('owner@example.test')->firstOrFail();
        $owner->markEmailAsVerified();
        $data = ['name' => 'Buyer', 'grants' => ['procurement.view', 'procurement.receive']];
        $this->actingAs($owner)->post('/admin/access/roles', $data)->assertSessionHasNoErrors();
        $role = AccessRole::sole();
        $this->post('/admin/access/roles', ['name' => 'Root', 'grants' => ['users.view']])->assertSessionHasErrors('grants');
        $this->post('/admin/company/team', ['name' => 'Buyer', 'email' => 'buyer@example.test', 'can_manage_vendors' => false, 'branch_id' => Branch::whereCompanyId($owner->company_id)->firstOrFail()->id, 'access_role_id' => $role->id])->assertSessionHasNoErrors();
        $staff = User::whereEmail('buyer@example.test')->firstOrFail();
        $staff->markEmailAsVerified();
        $this->assertSame($role->id, $staff->access_role_id);
        $this->actingAs($staff)->get('/admin/procurement')->assertOk();
        $this->post('/admin/procurement/orders')->assertForbidden();
        $this->get('/admin/access/roles')->assertForbidden();
        $this->actingAs($admin)->put('/admin/access/roles/'.$role->id, $data)->assertNotFound();
        $this->post('/admin/access/reset/'.$staff->id)->assertNotFound();
        $this->delete('/admin/users/'.$staff->id)->assertNotFound();
        $this->post('/admin/users', ['name' => 'Other', 'email' => 'other@example.test', 'is_active' => true, 'role' => 'custom:'.$role->id])->assertSessionHasErrors('role');
    }
}
