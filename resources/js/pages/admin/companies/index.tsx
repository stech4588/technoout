import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Company = {
    id: number;
    name: string;
    slug: string;
    is_active: boolean;
    users_count: number;
    administrators: { id: number; name: string; email: string; email_verified_at: string | null }[];
};
type PageLinks = { prev_page_url: string | null; next_page_url: string | null };

export default function Companies({ companies }: { companies: PageLinks & { data: Company[] } }) {
    const form = useForm({ name: '', slug: '', admin_name: '', email: '' });

    function create(event: FormEvent) {
        event.preventDefault();
        form.post('/admin/companies', { preserveScroll: true, onSuccess: () => form.reset() });
    }

    return (
        <AdminLayout title="Client companies">
            <Head title="Client companies" />
            <form onSubmit={create} className="admin-dash-card space-y-4">
                <h2 className="font-semibold">Create a company and invite its administrator</h2>
                <div className="grid gap-4 md:grid-cols-2">
                    <label className="space-y-1 text-sm"><span>Company name</span>
                        <input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="form-input w-full" />
                    </label>
                    <label className="space-y-1 text-sm"><span>Company code</span>
                        <input required pattern="[a-z0-9_-]+" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} className="form-input w-full" />
                    </label>
                    <label className="space-y-1 text-sm"><span>Administrator name</span>
                        <input required value={form.data.admin_name} onChange={(e) => form.setData('admin_name', e.target.value)} className="form-input w-full" />
                    </label>
                    <label className="space-y-1 text-sm"><span>Administrator email</span>
                        <input required type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} className="form-input w-full" />
                    </label>
                </div>
                {Object.entries(form.errors).map(([field, error]) => <p key={field} role="alert" className="text-sm text-red-600">{error}</p>)}
                <button type="submit" disabled={form.processing} className="admin-dialog-btn admin-dialog-primary">Create and invite</button>
            </form>
            <ul className="mt-6 grid gap-4">
                {companies.data.map((company) => (
                    <li key={company.id} className="admin-dash-card space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div><strong>{company.name}</strong>
                                <p className="text-sm text-slate-500">{company.slug} · {company.users_count} users · {company.is_active ? 'Active' : 'Suspended'}</p>
                            </div>
                            {company.slug !== 'viatech' && (
                                <button type="button" className="admin-dialog-btn admin-dialog-cancel" onClick={() => {
                                    if (company.is_active && !confirm(`Suspend access to ${company.name}?`)) return;
                                    router.patch(`/admin/companies/${company.id}/status`, { is_active: !company.is_active }, { preserveScroll: true });
                                }}>{company.is_active ? 'Suspend access' : 'Restore access'}</button>
                            )}
                        </div>
                        {company.administrators.map((admin) => (
                            <div key={admin.id} className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3 text-sm">
                                <span>{admin.name} · {admin.email} · {admin.email_verified_at ? 'Verified' : 'Setup pending'}</span>
                                {company.is_active && !admin.email_verified_at && (
                                    <button type="button" className="admin-dialog-btn admin-dialog-cancel" onClick={() => router.post(
                                        `/admin/companies/${company.id}/users/${admin.id}/invite`, {}, { preserveScroll: true },
                                    )}>Resend invite</button>
                                )}
                            </div>
                        ))}
                    </li>
                ))}
            </ul>
            <div className="mt-5 flex gap-4 text-sm">
                {companies.prev_page_url && <Link href={companies.prev_page_url}>Previous</Link>}
                {companies.next_page_url && <Link href={companies.next_page_url}>Next</Link>}
            </div>
        </AdminLayout>
    );
}
