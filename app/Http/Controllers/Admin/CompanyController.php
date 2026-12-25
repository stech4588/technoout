<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Models\BusinessProfile;
use App\Models\Company;
use App\Services\CompanyContext;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function index()
    {
        return Inertia::render('admin/companies/index', [
            'companies' => Company::withCount('users')->latest('id')
                ->paginate(20)->through(fn (Company $company) => [
                    ...$company->only('id', 'name', 'slug', 'is_active', 'users_count'),
                    'administrators' => $company->isPrimary() ? [] : $company->users()->role('Company Admin')->get(['id', 'name', 'email', 'email_verified_at']),
                ]),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['email' => $request->string('email')->lower()->trim()->toString()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'slug' => ['required', 'alpha_dash:ascii', 'lowercase', 'max:100', Rule::unique('companies', 'slug')],
            'admin_name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
        ]);

        $admin = DB::transaction(function () use ($data) {
            $company = Company::create(['name' => $data['name'], 'slug' => $data['slug']]);
            app(CompanyContext::class)->run($company->id, fn () => BusinessProfile::create(['name' => $company->name]));
            $user = $company->users()->create([
                'name' => $data['admin_name'],
                'email' => $data['email'],
                'password' => Str::password(48),
                'invited_at' => now(),
                'is_active' => true,
            ]);
            $user->assignRole('Company Admin');
            $user->givePermissionTo('vendors.manage');
            Audit::record('companies.created', $company, [], ['initial_admin_id' => $user->id]);

            return $user;
        });

        return $this->invite($admin, 'Company created.');
    }

    public function status(Request $request, Company $company)
    {
        abort_if($company->isPrimary(), 422, 'The original ViaTech workspace cannot be suspended.');
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        DB::transaction(function () use ($company, $data) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $before = $company->only('is_active');
            $company->update($data);

            if (!$company->is_active) {
                $company->users()->update(['remember_token' => null]);
                DB::table('sessions')->whereIn('user_id', $company->users()->select('id'))->delete();
            }

            Audit::record('companies.status_updated', $company, $before, $company->only('is_active'));
        });

        return back()->with('success', 'Company access updated.');
    }

    public function resend(Company $company, int $user)
    {
        abort_if($company->isPrimary() || !$company->is_active, 422, 'Invitations require an active client company.');
        $admin = $company->users()->role('Company Admin')->where('is_active', true)->whereNull('email_verified_at')->findOrFail($user);

        return $this->invite($admin, 'Company administrator invitation requested.');
    }

    private function invite(User $user, string $message)
    {
        try {
            $status = Password::sendResetLink(['email' => $user->email]);
        } catch (\Exception) {
            return back()->with('error', $message.' Email could not be sent. Retry the invitation from the company list.');
        }

        return $status === Password::RESET_LINK_SENT
            ? back()->with('success', $message.' Password setup email submitted.')
            : back()->with('error', $message.' '.trans($status));
    }
}
