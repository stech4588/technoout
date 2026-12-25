<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessRole;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use App\Services\AccessMatrix;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class AccessController extends Controller
{
    private function manager(Request $request): User
    {
        $user = $request->user();
        abort_if($user->branch_id || ! $user->hasRole($user->company->isPrimary() ? 'Super Admin' : 'Company Admin'), 403);

        return $user;
    }

    public function roles(Request $request)
    {
        $actor = $this->manager($request);

        $builtIns = Role::whereIn('name', $actor->company->isPrimary() ? AccessMatrix::PRESETS : ['Company Admin', 'Company Staff'])
            ->with('permissions:id,name')->orderBy('name')->get()
            ->map(fn (Role $role) => [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values(),
            ]);

        return Inertia::render('admin/access/roles', [
            'builtIns' => $builtIns,
            'selectedRole' => $request->integer('role') ?: null,
            'modules' => AccessMatrix::modules($actor),
            'profiles' => AccessRole::withCount('members')->orderBy('name')->get(),
            'primary' => $actor->company->isPrimary(),
        ]);
    }

    public function saveRole(Request $request, ?int $id = null)
    {
        $actor = $this->manager($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('access_roles')->where('company_id', $actor->company_id)->ignore($id)],
            'grants' => 'required|array|min:1', 'grants.*' => 'required|string|distinct|max:60',
        ]);
        if (in_array(strtolower($data['name']), array_map('strtolower', [...AccessMatrix::PRESETS, 'Company Staff', 'Company Admin']))) {
            throw ValidationException::withMessages(['name' => 'Choose a name different from a built-in role.']);
        }
        $data['grants'] = array_values($data['grants']);
        $permissions = AccessMatrix::validateGrants($actor, $data['grants']);
        DB::transaction(function () use ($actor, $id, $data, $permissions) {
            $role = $id ? AccessRole::lockForUpdate()->findOrFail($id) : new AccessRole;
            $before = $role->only(['name', 'grants']);
            $role->fill($data)->save();
            foreach ($role->members()->whereCompanyId($actor->company_id)->lockForUpdate()->get() as $member) {
                $member->syncPermissions($permissions);
            }
            Audit::record($id ? 'access.role_updated' : 'access.role_created', $role, $before, $data);
        }, 3);

        return back()->with('success', 'Role saved. Assigned users receive updated permissions on their next request.');
    }

    public function deleteRole(Request $request, int $id)
    {
        $this->manager($request);
        DB::transaction(function () use ($id) {
            $role = AccessRole::lockForUpdate()->findOrFail($id);
            if ($role->members()->exists()) {
                throw ValidationException::withMessages(['name' => 'Reassign every member before removing this role.']);
            }
            Audit::record('access.role_removed', $role, $role->only(['name', 'grants']));
            $role->delete();
        });

        return back()->with('success', 'Unused role removed.');
    }

    public function users(Request $request, ?int $id = null)
    {
        $actor = $this->manager($request);
        abort_unless($actor->company->isPrimary(), 403);
        $query = $actor->company->users()->with(['roles', 'accessRole']);
        $editing = $id ? (clone $query)->findOrFail($id) : null;
        abort_if($editing?->is($actor), 403, 'You cannot change your own access.');
        $present = fn (User $u) => [
            ...$u->only(['id', 'name', 'email', 'is_active', 'branch_id', 'email_verified_at']),
            'role' => $u->access_role_id ? 'custom:'.$u->access_role_id : $u->getRoleNames()->first(),
            'label' => $u->accessRole?->name ?? $u->getRoleNames()->first(),
        ];

        return Inertia::render('admin/access/users', [
            'members' => $query->orderBy('name')->get()->map($present),
            'editing' => $editing ? $present($editing) : null,
            'creating' => $request->routeIs('admin.users.create'),
            'branches' => Branch::orderBy('name')->get(['id', 'name', 'code']),
            'presets' => AccessMatrix::PRESETS,
            'profiles' => AccessRole::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function saveUser(Request $request, ?int $id = null)
    {
        $actor = $this->manager($request);
        abort_unless($actor->company->isPrimary(), 403);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($id)],
            'role' => ['required', 'string', Rule::in([...AccessMatrix::PRESETS, ...AccessRole::pluck('id')->map(fn ($v) => 'custom:'.$v)])],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $actor->company_id)],
            'is_active' => 'required|boolean',
        ]);
        if ($data['role'] === 'Super Admin' && ! empty($data['branch_id'])) {
            throw ValidationException::withMessages(['branch_id' => 'Super Admin requires company-wide access.']);
        }
        [$user, $emailChanged] = DB::transaction(function () use ($actor, $id, $data) {
            if ($id) {
                $admins = $actor->company->users()->role('Super Admin')->where('is_active', true)->orderBy('id')->lockForUpdate()->pluck('id');
                abort_unless($admins->contains($actor->id), 403);
            }
            $user = $id ? $actor->company->users()->lockForUpdate()->findOrFail($id) : new User;
            abort_if($actor->is($user), 403, 'You cannot change your own access.');
            $emailChanged = $id && strtolower($data['email']) !== $user->email;
            if ($emailChanged) {
                Password::broker()->deleteToken($user);
                $user->email = strtolower($data['email']);
                Password::broker()->deleteToken($user);
                $user->email_verified_at = null;
                $user->password = Str::password(48);
                $user->invited_at = now();
            }
            $before = $user->only('branch_id', 'is_active', 'access_role_id') + ['role' => $id ? $user->getRoleNames()->first() : null];
            if (! $id) {
                $user->company_id = $actor->company_id;
                $user->email = strtolower($data['email']);
                $user->password = Str::password(48);
                $user->invited_at = now();
            }
            $user->name = $data['name'];
            $user->is_active = $data['is_active'];
            $user->branch_id = $data['branch_id'] ?? null;
            $user->access_role_id = null;
            $user->remember_token = null;
            $user->save();
            if (str_starts_with($data['role'], 'custom:')) {
                AccessMatrix::assign($actor, $user, (int) substr($data['role'], 7));
            } else {
                $user->syncPermissions([]);
                $user->syncRoles([$data['role']]);
            }
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Audit::record($id ? 'access.user_updated' : 'access.user_created', $user, $before, collect($data)->except('email')->all() + ['email_changed' => $emailChanged]);

            return [$user, $emailChanged];
        }, 3);
        $to = to_route('admin.users.index');
        if ((! $id || $emailChanged) && $user->is_active) {
            return $this->sendLink($user, $to, $emailChanged ? 'Email updated. ' : 'User created. ');
        }

        return $to->with('success', 'User saved.');
    }

    public function deleteUser(Request $request, int $id)
    {
        $actor = $this->manager($request);
        abort_unless($actor->company->isPrimary(), 403);
        abort_if($actor->id === $id, 403, 'You cannot delete your own account.');

        DB::transaction(function () use ($actor, $id) {
            $admins = $actor->company->users()->role('Super Admin')->where('is_active', true)->orderBy('id')->lockForUpdate()->pluck('id');
            abort_unless($admins->contains($actor->id), 403);
            $user = $actor->company->users()->lockForUpdate()->findOrFail($id);

            Audit::record('access.user_deleted', $user, $user->only(['is_active', 'branch_id', 'access_role_id']) + [
                'role' => $user->getRoleNames()->first(),
            ]);
            $user->syncPermissions([]);
            $user->syncRoles([]);
            $user->forceFill(['is_active' => false, 'remember_token' => null, 'access_role_id' => null])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Password::broker()->deleteToken($user);
            $user->delete();
        }, 3);

        return to_route('admin.users.index')->with('success', 'User deleted and access revoked.');
    }

    public function reset(Request $request, int $id)
    {
        $actor = $this->manager($request);
        $target = $actor->company->users()->where('is_active', true)
            ->when(! $actor->company->isPrimary(), fn ($q) => $q->role('Company Staff'))->findOrFail($id);
        abort_if($actor->is($target), 403);

        return $this->sendLink($target, back());
    }

    private function sendLink(User $user, $redirect, string $prefix = '')
    {
        try {
            $status = Password::sendResetLink(['email' => $user->email]);
        } catch (\Throwable) {
            return $redirect->with('error', $prefix.'Email failed. Check mail settings.');
        }
        if ($status !== Password::RESET_LINK_SENT) {
            return $redirect->with('error', $prefix.trans($status));
        }
        Audit::record('access.password_link_requested', $user);

        return $redirect->with('success', $prefix.(config('mail.default') === 'log' ? 'Local log mode. Password link logged only.' : 'Password setup link submitted.'));
    }

    public function activity(Request $request)
    {
        $actor = $this->manager($request);
        $people = $actor->company->users()->withTrashed()->pluck('name', 'id');
        $events = ActivityLog::whereIn('user_id',$people->keys())->latest('id')->paginate(30,['id', 'action', 'user_id', 'subject_type', 'subject_id', 'created_at']);

        return Inertia::render('admin/access/activity',['events' => $events, 'people' => $people]);
    }
}
