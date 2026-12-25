import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

const workflowPermissions = [
    ['sales_access', 'Sales and quotations'],
    ['billing_access', 'Invoice preparation and payments'],
    ['approval_access', 'Review and approve documents'],
    ['purchase_access', 'Purchasing and receiving'],
] as const;

type WorkflowAccess = Record<(typeof workflowPermissions)[number][0], boolean>;

type Staff = WorkflowAccess & {
    access_role_id: number | null;
    branch_id: number | null;
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    can_manage_vendors: boolean;
    can_manage_customers: boolean;
    email_verified_at: string | null;
};

export default function CompanyTeam({
    company,
    staff,
    profiles,
    branches,
    canManageVendors,
    canManageCustomers,
}: {
    company: { name: string };
    branches: { id: number; name: string }[];
    profiles: { id: number; name: string }[];
    staff: { data: Staff[]; prev_page_url: string | null; next_page_url: string | null };
    canManageVendors: boolean;
    canManageCustomers: boolean;
}) {
    const form = useForm<
        WorkflowAccess & {
            name: string;
            email: string;
            access_role_id: string;
            branch_id: string;
            can_manage_vendors: boolean;
            can_manage_customers: boolean;
        }
    >({
        name: '',
        email: '',
        access_role_id: '',
        branch_id: String(branches[0]?.id ?? ''),
        can_manage_vendors: false,
        can_manage_customers: false,
        sales_access: false,
        billing_access: false,
        approval_access: false,
        purchase_access: false,
    });

    function create(event: FormEvent) {
        event.preventDefault();
        form.post('/admin/company/team', { preserveScroll: true, onSuccess: () => form.reset() });
    }

    function update(
        user: Staff,
        change: Partial<
            Pick<Staff, 'access_role_id' | 'is_active' | 'can_manage_vendors' | 'can_manage_customers' | 'branch_id' | keyof WorkflowAccess>
        >,
    ) {
        router.patch(
            `/admin/company/team/${user.id}`,
            {
                is_active: user.is_active,
                access_role_id: user.access_role_id,
                ...(user.branch_id ? { branch_id: user.branch_id } : {}),
                can_manage_vendors: user.can_manage_vendors,
                can_manage_customers: user.can_manage_customers,
                sales_access: user.sales_access,
                billing_access: user.billing_access,
                approval_access: user.approval_access,
                purchase_access: user.purchase_access,
                ...change,
            },
            { preserveScroll: true },
        );
    }

    return (
        <AdminLayout title={`${company.name} team`} backHref="/admin">
            <Head title="Company team" />
            <form onSubmit={create} className="admin-dash-card space-y-4">
                <h2 className="font-semibold">Invite a team member</h2>
                <div className="grid gap-4 md:grid-cols-2">
                    <label className="space-y-1 text-sm">
                        <span>Name</span>
                        <input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="form-input w-full" />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>Email</span>
                        <input
                            required
                            type="email"
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                            className="form-input w-full"
                        />
                    </label>
                </div>
                <label className="block text-sm">
                    Assigned branch
                    <select
                        required
                        value={form.data.branch_id}
                        onChange={(e) => form.setData('branch_id', e.target.value)}
                        className="form-input w-full"
                    >
                        {branches.map((branch) => (
                            <option key={branch.id} value={branch.id}>
                                {branch.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Access role
                    <select
                        className="form-input w-full"
                        value={form.data.access_role_id}
                        onChange={(e) => form.setData('access_role_id', e.target.value)}
                    >
                        <option value="">Manual permissions</option>
                        {profiles.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </select>
                </label>
                {!form.data.access_role_id && (
                    <>
                        {canManageVendors && (
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.can_manage_vendors}
                                    onChange={(e) => form.setData('can_manage_vendors', e.target.checked)}
                                />
                                Manage suppliers
                            </label>
                        )}
                        {canManageCustomers && (
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.can_manage_customers}
                                    onChange={(e) => form.setData('can_manage_customers', e.target.checked)}
                                />
                                Manage customers
                            </label>
                        )}
                        <p className="text-sm text-slate-400">Recording supplier payments requires both purchasing and billing access.</p>
                        {workflowPermissions.map(([key, label]) => (
                            <label key={key} className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={form.data[key]} onChange={(event) => form.setData(key, event.target.checked)} />
                                {label}
                            </label>
                        ))}
                    </>
                )}
                {Object.entries(form.errors).map(([field, error]) => (
                    <p key={field} role="alert" className="text-sm text-red-600">
                        {error}
                    </p>
                ))}
                <button type="submit" disabled={form.processing} className="admin-dialog-btn admin-dialog-primary">
                    Invite team member
                </button>
            </form>
            <ul className="mt-6 grid gap-4">
                {staff.data.map((user) => (
                    <li key={user.id} className="admin-dash-card flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <strong>{user.name}</strong>
                            <p className="text-sm text-slate-500">
                                {user.email} · {user.is_active ? (user.email_verified_at ? 'Active' : 'Setup pending') : 'Disabled'}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="text-sm">
                                Branch
                                <select
                                    value={user.branch_id ?? ''}
                                    className="form-input"
                                    onChange={(e) => update(user, { branch_id: Number(e.target.value) })}
                                >
                                    {!user.branch_id && (
                                        <option value="" disabled>
                                            Select branch
                                        </option>
                                    )}
                                    {branches.map((branch) => (
                                        <option key={branch.id} value={branch.id}>
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Access role
                                <select
                                    className="form-input w-full"
                                    value={user.access_role_id ?? ''}
                                    onChange={(e) => {
                                        if (e.target.value || confirm('Removing this role resets permissions to dashboard only. Continue?'))
                                            update(user, { access_role_id: Number(e.target.value) || null });
                                    }}
                                >
                                    <option value="">Manual permissions</option>
                                    {profiles.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            {!user.access_role_id && (
                                <>
                                    {canManageCustomers && (
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={user.can_manage_customers}
                                                onChange={(e) => update(user, { can_manage_customers: e.target.checked })}
                                            />
                                            Manage customers
                                        </label>
                                    )}
                                    {canManageVendors && (
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={user.can_manage_vendors}
                                                onChange={(e) => update(user, { can_manage_vendors: e.target.checked })}
                                            />
                                            Manage suppliers
                                        </label>
                                    )}
                                    {workflowPermissions.map(([key, label]) => (
                                        <label key={key} className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={user[key]}
                                                onChange={(event) => update(user, { [key]: event.target.checked })}
                                            />
                                            {label}
                                        </label>
                                    ))}
                                </>
                            )}
                            {user.is_active && user.email_verified_at && (
                                <button
                                    className="admin-dialog-btn admin-dialog-cancel"
                                    onClick={() => confirm('Send password reset link?') && router.post('/admin/access/reset/' + user.id)}
                                >
                                    Reset password
                                </button>
                            )}
                            <button
                                type="button"
                                className="admin-dialog-btn admin-dialog-cancel"
                                onClick={() => update(user, { is_active: !user.is_active })}
                            >
                                {user.is_active ? 'Disable' : 'Enable'}
                            </button>
                            {user.is_active && !user.email_verified_at && (
                                <button
                                    type="button"
                                    className="admin-dialog-btn admin-dialog-cancel"
                                    onClick={() => router.post(`/admin/company/team/${user.id}/invite`, {}, { preserveScroll: true })}
                                >
                                    Resend invite
                                </button>
                            )}
                        </div>
                    </li>
                ))}
                {staff.data.length === 0 && <li className="admin-dash-card text-sm">No staff accounts yet.</li>}
            </ul>
            <div className="mt-5 flex gap-4 text-sm">
                {staff.prev_page_url && <Link href={staff.prev_page_url}>Previous</Link>}
                {staff.next_page_url && <Link href={staff.next_page_url}>Next</Link>}
            </div>
        </AdminLayout>
    );
}
