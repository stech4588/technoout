import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, usePage } from '@inertiajs/react';

export default function CompanyDashboard({
    company,
    vendorCount,
    customerCount,
    manageTeam,
}: {
    company: { name: string };
    vendorCount: number | null;
    customerCount: number | null;
    manageTeam: boolean;
}) {
    const permissions: string[] = usePage<any>().props.auth.user.permissions;
    const matrix = usePage<any>().props.auth.user.matrix;
    const modules = [
        ['inquiries.manage', 'Sales inquiries', 'inquiries'],
        ['quotations.manage', 'Quotations', 'quotations'],
        ['invoices.manage', 'Invoices', 'invoices'],
        ['payments.manage', 'Customer payments', 'payments'],
        ['purchase.manage', 'Purchase orders', 'procurement'],
        ['purchase.approve', 'Purchase requests', 'procurement/requests'],
        ['products.manage', 'Products', 'products'],
        ['products.manage', 'Categories', 'categories'],
        ['ledger.view', 'General ledger', 'ledger'],
    ].filter(([permission, , path]) => (matrix ? matrix.includes(path.split('/')[0] + '.view') : permissions.includes(permission)));
    return (
        <AdminLayout title={company.name}>
            <Head title="Company dashboard" />
            <div className="grid gap-4 sm:grid-cols-2">
                {modules.map(([, name, path]) => (
                    <Link key={path} href={'/admin/' + path} className="admin-dash-card font-semibold">
                        {name} →
                    </Link>
                ))}
                {vendorCount !== null && (
                    <Link href="/admin/vendors" className="admin-dash-card">
                        <p className="text-sm text-slate-500">Suppliers</p>
                        <p className="mt-2 text-3xl font-bold">{vendorCount}</p>
                    </Link>
                )}
                {customerCount !== null && (
                    <Link href="/admin/customers" className="admin-dash-card">
                        <p className="text-sm text-slate-500">Customers</p>
                        <p className="mt-2 text-3xl font-bold">{customerCount}</p>
                    </Link>
                )}
                {manageTeam && (
                    <Link href="/admin/company/team" className="admin-dash-card">
                        <p className="font-semibold">Manage team</p>
                        <p className="mt-2 text-sm text-slate-500">Invite staff and review their access.</p>
                    </Link>
                )}
            </div>
            {vendorCount === null && customerCount === null && !manageTeam && !modules.length && (
                <p className="admin-dash-card text-sm">Your company administrator can grant access to available modules.</p>
            )}
        </AdminLayout>
    );
}
