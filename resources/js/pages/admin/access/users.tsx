import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, ShieldCheck, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import './access.css';
type Member = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    label: string | null;
    is_active: boolean;
    branch_id: number | null;
    email_verified_at: string | null;
};
type Named = { id: number; name: string };
type Props = { members: Member[]; editing: Member | null; creating: boolean; branches: Named[]; profiles: Named[]; presets: string[] };
export default function Users({ members, editing, creating, branches, profiles, presets }: Props) {
    const deletion = useForm({});
    const [q, setQ] = useState('');
    const self = usePage<{ auth: { user: { id: number } } }>().props.auth.user.id;
    const form = useForm({
        name: editing?.name ?? '',
        email: editing?.email ?? '',
        role: editing?.role ?? '',
        branch_id: String(editing?.branch_id ?? ''),
        is_active: editing?.is_active ?? true,
    });
    const show = creating || !!editing;
    const title = creating ? 'Create user' : editing ? 'Edit user' : 'Users';
    const shown = members.filter((m) => [m.name, m.email, m.label].join(' ').toLowerCase().includes(q.trim().toLowerCase()));
    return (
        <AdminLayout title={title} backHref={show ? '/admin/users' : undefined} backLabel="All users">
            <Head title={title} />
            <div className="access-space">
                <div className="access-line">
                    <div>
                        <h2>{show ? 'Account & access' : 'ViaTech users'}</h2>
                        <p>
                            {show
                                ? 'Select a preset or company role. The user sets their password through a setup link.'
                                : 'Manage internal accounts. Client companies manage their own staff.'}
                        </p>
                    </div>
                    <Link href="/admin/access/roles" className="admin-dialog-btn admin-dialog-cancel">
                        <ShieldCheck size={16} />
                        Roles & permissions
                    </Link>
                </div>
                {show ? (
                    <form
                        className="admin-dash-panel space-y-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (editing) form.put('/admin/users/' + editing.id);
                            else form.post('/admin/users');
                        }}
                    >
                        <div className="grid gap-5 md:grid-cols-2">
                            <label>
                                Full name
                                <input
                                    required
                                    maxLength={150}
                                    className="form-input"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                />
                            </label>
                            <label>
                                Email address
                                <input
                                    type="email"
                                    required
                                    className="form-input"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                            </label>
                            <label>
                                Role
                                <select required className="form-input" value={form.data.role} onChange={(e) => form.setData('role', e.target.value)}>
                                    <option value="" disabled>
                                        Choose a role
                                    </option>
                                    <optgroup label="Custom roles">
                                        {profiles.map((r) => (
                                            <option key={r.id} value={'custom:' + r.id}>
                                                {r.name}
                                            </option>
                                        ))}
                                    </optgroup>
                                    <optgroup label="Built-in roles">
                                        {presets.map((r) => (
                                            <option key={r}>{r}</option>
                                        ))}
                                    </optgroup>
                                </select>
                            </label>
                            <label>
                                Branch access
                                <select
                                    className="form-input"
                                    value={form.data.branch_id}
                                    onChange={(e) => form.setData('branch_id', e.target.value)}
                                >
                                    <option value="">All branches</option>
                                    {branches.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>
                        {editing && form.data.email.trim().toLowerCase() !== editing.email && (
                            <p>Changing the email signs this user out and requires password setup at the new address.</p>
                        )}
                        <p>
                            Branch limits apply to transactions and warehouses. Customer, supplier and catalog records are company-wide. Branch users
                            cannot open the general ledger.
                        </p>
                        {form.data.role === 'Super Admin' && (
                            <div className="rounded-xl bg-amber-400/10 p-4 text-amber-200">
                                Full platform access, including company provisioning and user management.
                            </div>
                        )}
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />
                            Active account
                        </label>
                        {Object.values(form.errors).map((m) => (
                            <p className="text-red-300" role="alert" key={m}>
                                {m}
                            </p>
                        ))}
                        <div className="flex gap-3">
                            <button className="admin-primary-cta" disabled={form.processing || !form.data.role || editing?.id === self}>
                                {creating ? (form.data.is_active ? 'Create and invite' : 'Create disabled user') : 'Save changes'}
                            </button>
                            <Link href="/admin/users" className="admin-dialog-btn admin-dialog-cancel">
                                Cancel
                            </Link>
                        </div>
                    </form>
                ) : (
                    <>
                        <div className="access-line">
                            <input
                                className="form-input max-w-sm"
                                type="search"
                                aria-label="Search users"
                                placeholder="Search names, roles or emails"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                            />
                            <Link className="admin-primary-cta" href="/admin/users/create">
                                <UserPlus size={16} />
                                Create user
                            </Link>
                        </div>
                        {shown.map((m) => (
                            <div key={m.id} className="admin-dash-card access-line">
                                <div>
                                    <strong>{m.name}</strong>
                                    <p>{m.email}</p>
                                </div>
                                <div>
                                    {m.role?.startsWith('custom:') ? (
                                        <Link
                                            className="font-semibold text-blue-300 underline underline-offset-4"
                                            href={'/admin/access/roles?role=' + m.role.slice(7)}
                                        >
                                            {m.label}
                                        </Link>
                                    ) : (
                                        <strong>{m.label || 'No role'}</strong>
                                    )}
                                    <p>{branches.find((b) => b.id === m.branch_id)?.name || 'All branches'}</p>
                                </div>
                                <span className="state-tag" data-state={m.is_active ? 'paid' : 'void'}>
                                    {m.is_active ? (m.email_verified_at ? 'Active' : 'Setup pending') : 'Disabled'}
                                </span>
                                {m.id === self ? (
                                    <span className="text-blue-300">Your account</span>
                                ) : (
                                    <div className="flex flex-wrap gap-2">
                                        <Link className="admin-action-btn" href={'/admin/users/' + m.id + '/edit'}>
                                            <Pencil size={15} /> Edit user
                                        </Link>
                                        <button
                                            type="button"
                                            className="admin-action-btn admin-action-danger"
                                            disabled={deletion.processing}
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        'Delete ' +
                                                            m.name +
                                                            ' (' +
                                                            m.email +
                                                            ')? This revokes access and retains activity and financial records.',
                                                    )
                                                ) {
                                                    deletion.delete('/admin/users/' + m.id, { preserveScroll: true });
                                                }
                                            }}
                                        >
                                            <Trash2 size={15} /> Delete user
                                        </button>
                                        {m.is_active && (
                                            <button
                                                className="admin-action-btn"
                                                onClick={() => {
                                                    if (confirm('Request a password setup link for ' + m.email + '?'))
                                                        router.post('/admin/access/reset/' + m.id);
                                                }}
                                            >
                                                Reset password
                                            </button>
                                        )}
                                    </div>
                                )}
                            </div>
                        ))}
                        {!shown.length && <p>No matching users.</p>}
                    </>
                )}
            </div>
        </AdminLayout>
    );
}
