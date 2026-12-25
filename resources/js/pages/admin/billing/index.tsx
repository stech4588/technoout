import AdminLayout from '@/layouts/admin-layout';
import { Head, Link } from '@inertiajs/react';

type Quote = { id: number; number: string; customer_name: string; currency: string; total: string };
export default function Billable({ quotes }: { quotes: { data: Quote[]; prev_page_url: string | null; next_page_url: string | null } }) {
    return (
        <AdminLayout title="Accepted quotations" backHref="/admin/invoices" backLabel="Back to invoices">
            <Head title="Accepted quotations" />
            <div className="space-y-4">
                {quotes.data.map((q) => (
                    <Link className="admin-dash-card flex flex-wrap justify-between gap-3" key={q.id} href={'/admin/quotations/' + q.id + '/billing'}>
                        <strong>
                            {q.number} · {q.customer_name}
                        </strong>
                        <span>
                            {q.currency} {q.total}
                        </span>
                        <span className="text-blue-300">Fulfilment and billing →</span>
                    </Link>
                ))}
                {!quotes.data.length && <p>No accepted quotations yet.</p>}
                {quotes.prev_page_url && (
                    <Link className="admin-action-btn" href={quotes.prev_page_url}>
                        Previous
                    </Link>
                )}
                {quotes.next_page_url && (
                    <Link className="admin-action-btn" href={quotes.next_page_url}>
                        Next
                    </Link>
                )}
            </div>
        </AdminLayout>
    );
}
