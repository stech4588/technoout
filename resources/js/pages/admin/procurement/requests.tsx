import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Errors } from './index';

type Option = { id: number; name: string };
type RequestSummary = {
    id: number;
    number: string;
    subject: string;
    bids_count: number;
    approved_at: string | null;
    purchase_order_id: number | null;
};

export default function Requests({
    requests,
    products,
    warehouses,
}: {
    requests: { data: RequestSummary[]; prev_page_url: string | null; next_page_url: string | null };
    products: Option[];
    warehouses: Option[];
}) {
    const { auth } = usePage<{ auth: { user: { matrix?: string[] | null; permissions: string[] } } }>().props;
    const form = useForm({ subject: '', warehouse_id: '', items: [{ product_id: '', quantity: '1' }] });

    return (
        <AdminLayout title="Purchase requests" backHref="/admin/procurement" backLabel="Back to procurement">
            <Head title="Purchase requests" />
            {(!auth.user.matrix || auth.user.matrix.includes('procurement.create')) && auth.user.permissions.includes('purchase.manage') && (
                <form
                    className="admin-dash-card space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/admin/procurement/requests');
                    }}
                >
                    <h2 className="font-semibold">Draft a purchase request</h2>
                    <label className="block text-sm">
                        Subject
                        <input
                            required
                            maxLength={160}
                            value={form.data.subject}
                            onChange={(e) => form.setData('subject', e.target.value)}
                            className="form-input w-full"
                        />
                    </label>
                    <label className="block text-sm">
                        Receiving warehouse
                        <select
                            required
                            value={form.data.warehouse_id}
                            onChange={(e) => form.setData('warehouse_id', e.target.value)}
                            className="form-input w-full"
                        >
                            <option value="">Select a warehouse</option>
                            {warehouses.map((warehouse) => (
                                <option key={warehouse.id} value={warehouse.id}>
                                    {warehouse.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    {form.data.items.map((item, index) => (
                        <div key={index} className="grid items-end gap-3 sm:grid-cols-[2fr_1fr_auto]">
                            <label className="text-sm">
                                Product
                                <select
                                    required
                                    value={item.product_id}
                                    className="form-input w-full"
                                    onChange={(e) =>
                                        form.setData(
                                            'items',
                                            form.data.items.map((row, i) => (i === index ? { ...row, product_id: e.target.value } : row)),
                                        )
                                    }
                                >
                                    <option value="">Select a product</option>
                                    {products.map((product) => (
                                        <option key={product.id} value={product.id}>
                                            {product.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-sm">
                                Quantity
                                <input
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    required
                                    value={item.quantity}
                                    className="form-input w-full"
                                    onChange={(e) =>
                                        form.setData(
                                            'items',
                                            form.data.items.map((row, i) => (i === index ? { ...row, quantity: e.target.value } : row)),
                                        )
                                    }
                                />
                            </label>
                            {form.data.items.length > 1 && (
                                <button
                                    type="button"
                                    className="admin-dialog-btn admin-dialog-cancel"
                                    onClick={() =>
                                        form.setData(
                                            'items',
                                            form.data.items.filter((_, i) => i !== index),
                                        )
                                    }
                                >
                                    Remove item
                                </button>
                            )}
                        </div>
                    ))}
                    <Errors errors={form.errors} />
                    <div className="flex gap-3">
                        <button
                            type="button"
                            className="admin-dialog-btn admin-dialog-cancel"
                            onClick={() => form.setData('items', [...form.data.items, { product_id: '', quantity: '1' }])}
                        >
                            Add item
                        </button>
                        <button
                            type="submit"
                            className="admin-dialog-btn admin-dialog-primary"
                            disabled={form.processing || warehouses.length === 0 || products.length === 0}
                        >
                            Create purchase request
                        </button>
                    </div>
                </form>
            )}
            <section className="admin-dash-card mt-5 space-y-3">
                <h2 className="font-semibold">Requests and bids</h2>
                {requests.data.length === 0 && <p className="text-sm text-slate-500">No purchase requests yet.</p>}
                <ul className="divide-y divide-slate-300/30">
                    {requests.data.map((request) => (
                        <li key={request.id} className="flex flex-wrap justify-between gap-3 py-3 text-sm">
                            <Link href={`/admin/procurement/requests/${request.id}`} className="font-semibold underline">
                                {request.number} · {request.subject}
                            </Link>
                            <span>
                                {request.purchase_order_id ? 'Awarded' : request.approved_at ? 'Approved' : 'Draft'} · {request.bids_count} supplier
                                bids
                            </span>
                        </li>
                    ))}
                </ul>
                <div className="flex gap-4 text-sm">
                    {requests.prev_page_url && <Link href={requests.prev_page_url}>Previous</Link>}
                    {requests.next_page_url && <Link href={requests.next_page_url}>Next</Link>}
                </div>
            </section>
        </AdminLayout>
    );
}
