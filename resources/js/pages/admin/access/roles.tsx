import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Save, ShieldCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';
import './access.css';

type Profile = { id: number; name: string; grants: string[]; members_count: number };
type Props = {
    builtIns: { name: string; permissions: string[] }[];
    selectedRole: number | null;
    profiles: Profile[];
    modules: Record<string, { label: string; actions: string[] }>;
    primary: boolean;
};
const verbs = ['view', 'create', 'edit', 'delete', 'approve', 'export', 'print', 'send', 'issue', 'void', 'reverse', 'receive', 'match', 'pay'];
const dependencies: Record<string, string> = { 'quotations.create': 'inquiries.view', 'payments.create': 'invoices.view' };
export default function Roles({ profiles, modules, primary, builtIns, selectedRole }: Props) {
    const [id, select] = useState<number | null>(profiles.some((role) => role.id === selectedRole) ? selectedRole : null);
    const current = profiles.find((r) => r.id === id);
    const form = useForm({ name: current?.name ?? '', grants: current?.grants ?? ([] as string[]) });
    function load(profile?: Profile) {
        select(profile?.id ?? null);
        form.clearErrors();
        form.setData({ name: profile?.name || '', grants: profile?.grants || [] });
    }
    function toggle(module: string, verb: string) {
        const key = module + '.' + verb;
        const grants = new Set(form.data.grants);
        if (grants.has(key)) {
            grants.delete(key);
            if (verb === 'view') for (const k of grants) if (k.startsWith(module + '.') || dependencies[k] === key) grants.delete(k);
        } else {
            grants.add(module + '.view');
            grants.add(key);
            if (dependencies[key]) grants.add(dependencies[key]);
        }
        form.setData('grants', Array.from(grants));
    }
    const actions = verbs.filter((v) => Object.values(modules).some((m) => m.actions.includes(v)));
    return (
        <AdminLayout title="Roles & permissions">
            <Head title="Roles & permissions" />
            <div className="access-space">
                <div className="access-line">
                    <div>
                        <h2>Manage roles</h2>
                        <p>Roles belong to this company. Choose a role to review or update its permissions.</p>
                    </div>
                    <Link className="admin-dialog-btn admin-dialog-cancel" href={primary ? '/admin/users' : '/admin/company/team'}>
                        Assign to users →
                    </Link>
                </div>
                <section className="admin-dash-panel space-y-3">
                    <h2>Built-in roles</h2>
                    <p>These presets are fixed. Assign a custom role to give a user a different set of permissions.</p>
                    <div className="grid gap-2 md:grid-cols-2">
                        {builtIns.map((role) => (
                            <details key={role.name} className="access-pill">
                                <summary className="cursor-pointer font-semibold">{role.name}</summary>
                                <ul className="mt-3 flex flex-wrap gap-2">
                                    {role.permissions.map((permission) => (
                                        <li key={permission} className="rounded-md bg-slate-900/50 px-2 py-1">
                                            {permission}
                                        </li>
                                    ))}
                                </ul>
                                {!role.permissions.length && <p>Permissions are assigned to each staff member.</p>}
                            </details>
                        ))}
                    </div>
                </section>
                <section className="admin-dash-panel space-y-4">
                    <div className="access-line">
                        <h2>Custom roles</h2>
                        <button className="admin-primary-cta" type="button" onClick={() => load()}>
                            <Plus size={16} /> Create custom role
                        </button>
                    </div>
                    {profiles.map((r) => (
                        <div key={r.id} className="access-line access-pill">
                            <div>
                                <strong>{r.name}</strong>
                                <p>
                                    {r.members_count} assigned · {r.grants.length} permissions
                                </p>
                            </div>
                            <button
                                type="button"
                                className="admin-action-btn"
                                aria-pressed={r.id === id}
                                onClick={() => {
                                    load(r);
                                    document.getElementById('permissions-matrix')?.scrollIntoView({ block: 'start' });
                                }}
                            >
                                Edit permissions
                            </button>
                        </div>
                    ))}
                    {!profiles.length && <p>No custom roles yet.</p>}
                </section>
                <form
                    id="permissions-matrix"
                    className="admin-dash-panel space-y-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const opts = { onSuccess: () => load() };
                        if (id) form.put('/admin/access/roles/' + id, opts);
                        else form.post('/admin/access/roles', opts);
                    }}
                >
                    <div className="access-line">
                        <label className="w-full max-w-md">
                            Role name
                            <input
                                required
                                maxLength={80}
                                className="form-input"
                                placeholder="e.g. Warehouse coordinator"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                            />
                        </label>
                        <span className="access-count">
                            <ShieldCheck size={16} />
                            {form.data.grants.length} permissions · {current?.members_count || 0} users
                        </span>
                    </div>
                    <div>
                        <h2>{current ? current.name + ' permissions' : 'New role permissions'}</h2>
                        <p>
                            View is selected automatically. Creating a quotation also requires inquiry access. Recording a payment requires invoice
                            access.
                        </p>
                    </div>
                    <div className="access-scroll">
                        <table className="access-matrix">
                            <thead>
                                <tr>
                                    <th>Module</th>
                                    {actions.map((v) => (
                                        <th scope="col" key={v}>
                                            {v}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {Object.entries(modules).map(([key, m]) => (
                                    <tr key={key}>
                                        <th scope="row">{m.label}</th>
                                        {actions.map((v) => (
                                            <td key={v}>
                                                {m.actions.includes(v) ? (
                                                    <input
                                                        aria-label={m.label + ' ' + v}
                                                        checked={form.data.grants.includes(key + '.' + v)}
                                                        type="checkbox"
                                                        onChange={() => toggle(key, v)}
                                                    />
                                                ) : (
                                                    <span aria-hidden>—</span>
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p>
                        Procurement · Create covers requests, bids, warehouses and orders. Approve includes awarding bids. Receive, Match and Pay
                        control goods receipts, supplier bills and supplier payments.
                    </p>
                    <p>
                        Export downloads the full visible register as CSV. Print opens a report or document PDF. A dash means that action is
                        unavailable.
                    </p>
                    {Object.values(form.errors).map((msg) => (
                        <div role="alert" key={msg} className="text-red-300">
                            {msg}
                        </div>
                    ))}
                    <div className="access-line">
                        <button className="admin-primary-cta" disabled={form.processing || !form.data.grants.length}>
                            <Save size={16} />
                            {id ? 'Save role changes' : 'Save new role'}
                        </button>
                        {current && (
                            <button
                                type="button"
                                disabled={!!current.members_count || form.processing}
                                className="admin-action-btn admin-action-danger"
                                onClick={() => {
                                    if (confirm('Remove unused role ' + current.name + '?'))
                                        form.delete('/admin/access/roles/' + id, { onSuccess: () => load() });
                                }}
                            >
                                <Trash2 size={14} />
                                Remove unused role
                            </button>
                        )}
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
