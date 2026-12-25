import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

type Named = { id: number; name: string; code?: string; sku?: string };
type Order = { id: number; number: string; vendor: Named; warehouse: Named; approved_at: string | null };
type Props = {
    orders: { data: Order[]; prev_page_url: string | null; next_page_url: string | null };
    vendors: Named[];
    branches: Named[];
    warehouses: Named[];
    products: Named[];
    received: { warehouse: string; product: string; received: string }[];
    requestKey: string;
};
type Item = { product_id: string; quantity: string; unit_cost: string };
const emptyItem: Item = { product_id: '', quantity: '1', unit_cost: '' };

export function Errors({ errors }: { errors: Record<string, string | undefined> }) {
    return (
        <>
            {Object.entries(errors).map(([key, message]) => (
                <p key={key} role="alert" className="text-sm text-red-600">
                    {message}
                </p>
            ))}
        </>
    );
}

export default function Procurement({ orders, vendors, branches, warehouses, products, received, requestKey }: Props) {
    const { auth } = usePage<{ auth: { user: { matrix?: string[] | null; permissions: string[]; roles: string[] } } }>().props;
    const canManage = (!auth.user.matrix || auth.user.matrix.includes('procurement.create')) && auth.user.permissions.includes('purchase.manage');
    const warehouse = useForm({ code: '', name: '', branch_id: '' });
    const branch = useForm({ code: '', name: '' });
    const canCreateBranch = auth.user.roles.some((role) => ['Super Admin', 'Company Admin'].includes(role));
    const order = useForm({ vendor_id: '', warehouse_id: '', items: [{ ...emptyItem }], request_key: requestKey });

    function changeItem(index: number, key: keyof Item, value: string) {
        order.setData(
            'items',
            order.data.items.map((item, i) => (i === index ? { ...item, [key]: value } : item)),
        );
    }

    return (
        <AdminLayout title="Procurement">
            <Head title="Procurement" />
            <div className="space-y-6">
                <Link href="/admin/procurement/requests" className="admin-dialog-btn admin-dialog-cancel">
                    Purchase requests and supplier bids
                </Link>
                {canCreateBranch && (
                    <form
                        className="admin-dash-card flex flex-wrap items-end gap-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            branch.post('/admin/branches', { preserveScroll: true, onSuccess: () => branch.reset() });
                        }}
                    >
                        <label className="text-sm">
                            Branch code
                            <input
                                required
                                value={branch.data.code}
                                onChange={(e) => branch.setData('code', e.target.value)}
                                className="form-input block"
                            />
                        </label>
                        <label className="text-sm">
                            Branch name
                            <input
                                required
                                value={branch.data.name}
                                onChange={(e) => branch.setData('name', e.target.value)}
                                className="form-input block"
                            />
                        </label>
                        <button type="submit" disabled={branch.processing} className="admin-dialog-btn admin-dialog-primary">
                            Create branch
                        </button>
                        <Errors errors={branch.errors} />
                    </form>
                )}
                {canManage && (
                    <div className="grid gap-5 lg:grid-cols-[1fr_2fr]">
                        <form
                            className="admin-dash-card space-y-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                warehouse.post('/admin/procurement/warehouses', { onSuccess: () => warehouse.reset() });
                            }}
                        >
                            <h2 className="font-semibold">Create warehouse</h2>
                            <label className="block text-sm">
                                Warehouse code
                                <input
                                    required
                                    value={warehouse.data.code}
                                    onChange={(e) => warehouse.setData('code', e.target.value)}
                                    className="form-input w-full"
                                />
                            </label>
                            <label className="block text-sm">
                                Warehouse name
                                <input
                                    required
                                    value={warehouse.data.name}
                                    onChange={(e) => warehouse.setData('name', e.target.value)}
                                    className="form-input w-full"
                                />
                            </label>
                            <label className="block text-sm">
                                Warehouse branch
                                <select
                                    value={warehouse.data.branch_id}
                                    onChange={(e) => warehouse.setData('branch_id', e.target.value)}
                                    className="form-input w-full"
                                >
                                    <option value="">Default branch</option>
                                    {branches.map((branch) => (
                                        <option key={branch.id} value={branch.id}>
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <Errors errors={warehouse.errors} />
                            <button type="submit" disabled={warehouse.processing} className="admin-dialog-btn admin-dialog-primary">
                                Create warehouse
                            </button>
                            {warehouses.length > 0 && <p className="text-sm text-slate-500">{warehouses.map((item) => item.name).join(', ')}</p>}
                        </form>
                        <form
                            className="admin-dash-card space-y-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                order.post('/admin/procurement/orders');
                            }}
                        >
                            <h2 className="font-semibold">Draft a purchase order</h2>
                            {(!vendors.length || !products.length || !warehouses.length) && (
                                <p className="text-sm text-slate-500">Add an active supplier, a product and a warehouse to start an order.</p>
                            )}
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="text-sm">
                                    Supplier
                                    <select
                                        required
                                        value={order.data.vendor_id}
                                        onChange={(e) => order.setData('vendor_id', e.target.value)}
                                        className="form-input w-full"
                                    >
                                        <option value="">Select a supplier</option>
                                        {vendors.map((item) => (
                                            <option key={item.id} value={item.id}>
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="text-sm">
                                    Receiving warehouse
                                    <select
                                        required
                                        value={order.data.warehouse_id}
                                        onChange={(e) => order.setData('warehouse_id', e.target.value)}
                                        className="form-input w-full"
                                    >
                                        <option value="">Select a warehouse</option>
                                        {warehouses.map((item) => (
                                            <option key={item.id} value={item.id}>
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </div>
                            {order.data.items.map((item, index) => (
                                <div key={index} className="grid items-end gap-2 border-t border-slate-300/30 pt-3 sm:grid-cols-[2fr_1fr_1fr_auto]">
                                    <label className="text-sm">
                                        Product
                                        <select
                                            required
                                            value={item.product_id}
                                            onChange={(e) => changeItem(index, 'product_id', e.target.value)}
                                            className="form-input w-full"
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
                                            required
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={item.quantity}
                                            onChange={(e) => changeItem(index, 'quantity', e.target.value)}
                                            className="form-input w-full"
                                        />
                                    </label>
                                    <label className="text-sm">
                                        Net unit cost
                                        <input
                                            required
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={item.unit_cost}
                                            onChange={(e) => changeItem(index, 'unit_cost', e.target.value)}
                                            className="form-input w-full"
                                        />
                                    </label>
                                    {order.data.items.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                order.setData(
                                                    'items',
                                                    order.data.items.filter((_, i) => i !== index),
                                                )
                                            }
                                            className="admin-dialog-btn admin-dialog-cancel"
                                        >
                                            Remove
                                        </button>
                                    )}
                                </div>
                            ))}
                            <div className="flex flex-wrap gap-3">
                                <button
                                    type="button"
                                    className="admin-dialog-btn admin-dialog-cancel"
                                    onClick={() => order.setData('items', [...order.data.items, { ...emptyItem }])}
                                >
                                    Add item
                                </button>
                                <button
                                    type="submit"
                                    disabled={order.processing || !vendors.length || !products.length || !warehouses.length}
                                    className="admin-dialog-btn admin-dialog-primary"
                                >
                                    Create draft order
                                </button>
                            </div>
                            <Errors errors={order.errors} />
                        </form>
                    </div>
                )}
                <section className="admin-dash-card space-y-3">
                    <h2 className="font-semibold">Purchase orders</h2>
                    {orders.data.length === 0 && <p className="text-sm text-slate-500">No purchase orders yet.</p>}
                    <ul className="divide-y divide-slate-300/30">
                        {orders.data.map((order) => (
                            <li key={order.id} className="flex flex-wrap justify-between gap-3 py-3 text-sm">
                                <Link href={`/admin/procurement/orders/${order.id}`} className="font-semibold underline">
                                    {order.number}
                                </Link>
                                <span>
                                    {order.vendor.name} · {order.warehouse.name} · {order.approved_at ? 'Approved' : 'Draft'}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <div className="flex gap-4 text-sm">
                        {orders.prev_page_url && <Link href={orders.prev_page_url}>Previous</Link>}
                        {orders.next_page_url && <Link href={orders.next_page_url}>Next</Link>}
                    </div>
                </section>
                <section className="admin-dash-card space-y-3">
                    <h2 className="font-semibold">Goods received by warehouse</h2>
                    {received.length === 0 && <p className="text-sm text-slate-500">No received goods yet.</p>}
                    <ul className="divide-y divide-slate-300/30">
                        {received.map((row) => (
                            <li key={row.warehouse + ' ' + row.product} className="py-2 text-sm">
                                {row.warehouse} · {row.product} · {row.received} received
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AdminLayout>
    );
}
