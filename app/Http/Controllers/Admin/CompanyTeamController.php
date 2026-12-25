<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CompanyTeamController extends Controller
{
    private const SALES_ACCESS = ['inquiries.manage', 'quotations.manage', 'emails.manage', 'products.manage'];

    private const BILLING_ACCESS = ['invoices.manage', 'payments.manage', 'emails.manage'];

    private const PURCHASE_ACCESS = ['purchase.manage'];

    private const APPROVAL_ACCESS = ['quotations.manage', 'quotations.approve', 'invoices.manage', 'invoices.approve', 'purchase.approve'];

    public function index(Request $request)
    {
        $company = $this->company($request);

        return Inertia::render('admin/companies/team', [
            'company' => $company->only('name'),
            'profiles' => \App\Models\AccessRole::orderBy('name')->get(['id','name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'canManageCustomers' => $request->user()->can('customers.manage'),
            'canManageVendors' => $request->user()->can('vendors.manage'),
            'staff' => $company->users()->role('Company Staff')->latest('id')->paginate(20)
                ->through(fn (User $user) => [
                    ...$user->only('id', 'name', 'email', 'is_active', 'email_verified_at', 'branch_id','access_role_id'),
                    'can_manage_customers' => $user->can('customers.manage'),
                    'sales_access' => $user->can('inquiries.manage'),
                    'billing_access' => $user->can('payments.manage'),
                    'approval_access' => $user->can('invoices.approve'),
                    'purchase_access' => $user->can('purchase.manage'),
                    'can_manage_vendors' => $user->can('vendors.manage'),
                ]),
        ]);
    }

    public function store(Request $request)
    {
        $company = $this->company($request);
        $request->merge(['email' => $request->string('email')->lower()->trim()->toString()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'can_manage_vendors' => ['required', 'boolean'],
            'can_manage_customers' => ['sometimes', 'boolean'],
            'branch_id' => ['sometimes', Rule::exists('branches', 'id')->where('company_id', $company->id)],
            ...$this->workflowRules(),
        ]);
        abort_if($data['can_manage_vendors'] && !$request->user()->can('vendors.manage'), 403);
        abort_if(($data['can_manage_customers'] ?? false) && !$request->user()->can('customers.manage'), 403);

        $staff = DB::transaction(function () use ($company, $data, $request) {
            $staff = $company->users()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Str::password(48),
                'invited_at' => now(),
                'is_active' => true,
            ]);
            $staff->forceFill(['branch_id' => $data['branch_id'] ?? Branch::mainId($company->id)])->save();
            $staff->assignRole('Company Staff');
            if(!empty($data['access_role_id'])){
                \App\Services\AccessMatrix::assign($request->user(),$staff,$data['access_role_id']);
                Audit::record('company_staff.created',$staff,[],['access_role_id'=>$data['access_role_id']]);
                return $staff;
            }
            if ($data['can_manage_vendors']) {
                $staff->givePermissionTo('vendors.manage');
            }
            if ($data['can_manage_customers'] ?? false) {
                $staff->givePermissionTo('customers.manage');
            }
            $staff->givePermissionTo($this->workflowPermissions($request->user(), $data));
            Audit::record('company_staff.created', $staff, [], ['company_id' => $company->id, 'can_manage_vendors' => $data['can_manage_vendors'], 'can_manage_customers' => $data['can_manage_customers'] ?? false]);

            return $staff;
        });

        return $this->invite($staff, 'Staff account created.');
    }

    public function update(Request $request, int $user)
    {
        $company = $this->company($request);
        $data = $request->validate(['is_active' => ['required', 'boolean'], 'can_manage_vendors' => ['required', 'boolean'], 'can_manage_customers' => ['sometimes', 'boolean'],
            'branch_id' => ['sometimes', Rule::exists('branches', 'id')->where('company_id', $company->id)],
            ...$this->workflowRules()]);
        abort_if($data['can_manage_vendors'] && !$request->user()->can('vendors.manage'), 403);
        abort_if(($data['can_manage_customers'] ?? false) && !$request->user()->can('customers.manage'), 403);

        DB::transaction(function () use ($company, $user, $data, $request) {
            $staff = $company->users()->role('Company Staff')->lockForUpdate()->findOrFail($user);
            $before = ['is_active' => $staff->is_active, 'can_manage_vendors' => $staff->can('vendors.manage'), 'can_manage_customers' => $staff->can('customers.manage')];
            $staff->forceFill(['is_active' => $data['is_active'], 'branch_id' => $data['branch_id'] ?? $staff->branch_id])->save();
            $roleId=array_key_exists('access_role_id',$data)?$data['access_role_id']:$staff->access_role_id;
            if($roleId){
                \App\Services\AccessMatrix::assign($request->user(),$staff,$roleId);
            }elseif($staff->access_role_id){
                $staff->forceFill(['access_role_id'=>null])->save();
                $staff->syncPermissions([]);
            }else{
            $permissions = $data['can_manage_vendors'] ? ['vendors.manage'] : [];
            if ($data['can_manage_customers'] ?? $before['can_manage_customers']) {
                $permissions[] = 'customers.manage';
            }
            $workflow = $data + [
                'sales_access' => $staff->can('inquiries.manage'),
                'billing_access' => $staff->can('payments.manage'),
                'approval_access' => $staff->can('invoices.approve'),
                'purchase_access' => $staff->can('purchase.manage'),
            ];
            $staff->syncPermissions([...$permissions, ...$this->workflowPermissions($request->user(), $workflow)]);
            }
            if (!$staff->is_active) {
                $staff->forceFill(['remember_token' => null])->save();
                DB::table('sessions')->where('user_id', $staff->id)->delete();
            }
            Audit::record('company_staff.access_updated', $staff, $before, $data);
        });

        return back()->with('success', 'Staff access updated.');
    }

    public function resend(Request $request, int $user)
    {
        $staff = $this->company($request)->users()->role('Company Staff')->where('is_active', true)->whereNull('email_verified_at')->findOrFail($user);

        return $this->invite($staff, 'Staff invitation requested.');
    }

    private function workflowRules(): array
    {
        return [
            'access_role_id' => ['nullable','integer',Rule::exists('access_roles','id')->where('company_id',request()->user()->company_id)],
            'sales_access' => ['sometimes', 'boolean'],
            'billing_access' => ['sometimes', 'boolean'],
            'approval_access' => ['sometimes', 'boolean'],
            'purchase_access' => ['sometimes', 'boolean'],
        ];
    }

    private function workflowPermissions(User $grantor, array $data): array
    {
        $grants = [
            ...(($data['sales_access'] ?? false) ? self::SALES_ACCESS : []),
            ...(($data['billing_access'] ?? false) ? self::BILLING_ACCESS : []),
            ...(($data['approval_access'] ?? false) ? self::APPROVAL_ACCESS : []),
            ...(($data['purchase_access'] ?? false) ? self::PURCHASE_ACCESS : []),
        ];
        foreach ($grants as $permission) {
            abort_unless($grantor->can($permission), 403);
        }

        return array_values(array_unique($grants));
    }

    private function company(Request $request): Company
    {
        $user = $request->user();
        abort_unless($user->hasRole('Company Admin') && !$user->company->isPrimary(), 403);

        return $user->company;
    }

    private function invite(User $user, string $message)
    {
        try {
            $status = Password::sendResetLink(['email' => $user->email]);
        } catch (\Exception) {
            return back()->with('error', $message.' Email could not be sent. Retry the invitation from the team list.');
        }

        return $status === Password::RESET_LINK_SENT
            ? back()->with('success', $message.' Password setup email submitted.')
            : back()->with('error', $message.' '.trans($status));
    }
}
