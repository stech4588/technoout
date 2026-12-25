import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Errors } from './index';

type Item = { product_id: number; description: string; quantity: number };
type Bid = { id: number; vendor: { name: string }; reference: string; lead_days: number | null; valid_until: string | null; total: string };
type Rfq = {
    id: number;
    number: string;
    subject: string;
    currency: string;
    requested_by: number;
    approved_at: string | null;
    purchase_order_id: number | null;
    requested_items: Item[];
    bids: Bid[];
};

export default function RequestDetail({ rfq, vendors }: { rfq: Rfq; vendors: { id: number; name: string }[] }) {
    const { auth } = usePage<{ auth: { user: { id: number; matrix?: string[] | null; permissions: string[] } } }>().props;
    const canApprove = auth.user.permissions.includes('purchase.approve');
    const canManage = (!auth.user.matrix || auth.user.matrix.includes('procurement.create')) && auth.user.permissions.includes('purchase.manage');
    const base = `/admin/procurement/requests/${rfq.id}`;
    const form = useForm({ vendor_id: '', reference: '', lead_days: '', valid_until: '', prices: {} as Record<number, string> });

    return (
        <AdminLayout title={`${rfq.number} · ${rfq.subject}`} backHref="/admin/procurement/requests" backLabel="Back to purchase requests">
            <Head title={rfq.number} />
            <div className="space-y-5">
                <section className="admin-dash-card space-y-3">
                    {rfq.purchase_order_id ? (
                        <Link className="underline" href={`/admin/procurement/orders/${rfq.purchase_order_id}`}>
                            Open awarded purchase order
                        </Link>
                    ) : (
                        <p>{rfq.approved_at ? 'Approved for supplier bids' : 'Awaiting approval'}</p>
                    )}
                    {!rfq.approved_at && canApprove && auth.user.id !== rfq.requested_by && (
                        <button type="button" className="admin-dialog-btn admin-dialog-primary" onClick={() => router.post(base + '/approve')}>
                            Approve purchase request
                        </button>
                    )}
                    <ul className="text-sm">
                        {rfq.requested_items.map((item) => (
                            <li key={item.product_id}>
                                {item.description} · {item.quantity}
                            </li>
                        ))}
                    </ul>
                </section>
                {rfq.approved_at && !rfq.purchase_order_id && canManage && (
                    <form
                        className="admin-dash-card space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(base + '/bids', { preserveScroll: true, onSuccess: () => form.reset() });
                        }}
                    >
                        <h2 className="font-semibold">Record a supplier bid</h2>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="text-sm">
                                Supplier
                                <select
                                    required
                                    value={form.data.vendor_id}
                                    onChange={(e) => form.setData('vendor_id', e.target.value)}
                                    className="form-input w-full"
                                >
                                    <option value="">Select a supplier</option>
                                    {vendors.map((vendor) => (
                                        <option key={vendor.id} value={vendor.id}>
                                            {vendor.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-sm">
                                Supplier quote reference
                                <input
                                    required
                                    value={form.data.reference}
                                    onChange={(e) => form.setData('reference', e.target.value)}
                                    className="form-input w-full"
                                />
                            </label>
                            <label className="text-sm">
                                Lead time in days
                                <input
                                    type="number"
                                    min="0"
                                    value={form.data.lead_days}
                                    onChange={(e) => form.setData('lead_days', e.target.value)}
                                    className="form-input w-full"
                                />
                            </label>
                            <label className="text-sm">
                                Valid until
                                <input
                                    type="date"
                                    value={form.data.valid_until}
                                    onChange={(e) => form.setData('valid_until', e.target.value)}
                                    className="form-input w-full"
                                />
                            </label>
                        </div>
                        {rfq.requested_items.map((item) => (
                            <label key={item.product_id} className="block text-sm">
                                Net unit cost for {item.description}
                                <input
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    required
                                    value={form.data.prices[item.product_id] ?? ''}
                                    className="form-input ml-2"
                                    onChange={(e) => form.setData('prices', { ...form.data.prices, [item.product_id]: e.target.value })}
                                />
                            </label>
                        ))}
                        <Errors errors={form.errors} />
                        <button type="submit" className="admin-dialog-btn admin-dialog-primary" disabled={form.processing || !vendors.length}>
                            Save supplier bid
                        </button>
                    </form>
                )}
                <section className="admin-dash-card space-y-3">
                    <h2 className="font-semibold">Compare supplier bids</h2>
                    {!rfq.bids.length && <p className="text-sm text-slate-500">No supplier bids yet.</p>}
                    <ul className="divide-y divide-slate-300/30">
                        {rfq.bids.map((bid) => (
                            <li key={bid.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                <div>
                                    <strong>{bid.vendor.name}</strong> · {bid.reference}
                                    <p>
                                        {rfq.currency} {bid.total} · {bid.lead_days ?? '—'} days · Valid until {bid.valid_until?.slice(0, 10) ?? '—'}
                                    </p>
                                </div>
                                {canApprove && !rfq.purchase_order_id && (
                                    <button
                                        type="button"
                                        className="admin-dialog-btn admin-dialog-primary"
                                        onClick={() => {
                                            if (confirm(`Create a draft purchase order from the bid by ${bid.vendor.name}?`))
                                                router.post(base + '/award', { bid_id: bid.id });
                                        }}
                                    >
                                        Accept bid and draft PO
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AdminLayout>
    );
}
