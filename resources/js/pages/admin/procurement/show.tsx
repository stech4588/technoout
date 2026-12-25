import AdminLayout from '@/layouts/admin-layout';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Errors } from './index';

type Payment = { id: number; amount: string; reference: string };
type Bill = { id: number; reference: string; total: string; payments: Payment[] };
type Receipt = { id: number; number: string; reference: string; items: { id: number; quantity: string; unit_cost: string }[]; bill: Bill | null };
type Order = {
    id: number;
    number: string;
    currency: string;
    prepared_by: number;
    approved_at: string | null;
    vendor: { name: string };
    warehouse: { name: string };
    items: { id: number; description: string; quantity: string; unit_cost: string }[];
    receipts: Receipt[];
};

const rounded = (value: number) => Math.round((value + Number.EPSILON) * 100) / 100;

export default function ShowOrder({
    order,
    received,
    receiptKey,
    paymentKey,
}: {
    order: Order;
    received: Record<number, string>;
    receiptKey: string;
    paymentKey: string;
}) {
    const { auth } = usePage<{ auth: { user: { id: number; matrix?: string[] | null; permissions: string[] } } }>().props;
    const canManage = auth.user.permissions.includes('purchase.manage');
    const approval = useForm({});
    const openLines = order.items
        .map((item) => ({ ...item, balance: rounded(Number(item.quantity) - Number(received[item.id] || 0)) }))
        .filter((item) => item.balance > 0);

    return (
        <AdminLayout title={order.number} backHref="/admin/procurement" backLabel="Back to procurement">
            <Head title={order.number} />
            <div className="space-y-5">
                <section className="admin-dash-card space-y-3">
                    <p>
                        {order.vendor.name} · {order.warehouse.name} · {order.approved_at ? 'Approved' : 'Awaiting approval'}
                    </p>
                    {!order.approved_at && auth.user.permissions.includes('purchase.approve') && auth.user.id !== order.prepared_by && (
                        <button
                            type="button"
                            disabled={approval.processing}
                            className="admin-dialog-btn admin-dialog-primary"
                            onClick={() => approval.post(`/admin/procurement/orders/${order.id}/approve`)}
                        >
                            Approve purchase order
                        </button>
                    )}
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    {['Item', 'Ordered', 'Received', 'Net unit cost'].map((label) => (
                                        <th key={label} className="py-2 pr-3">
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {order.items.map((item) => (
                                    <tr key={item.id} className="border-t border-slate-300/30">
                                        <td className="py-2 pr-3">{item.description}</td>
                                        <td>{item.quantity}</td>
                                        <td>{received[item.id] || 0}</td>
                                        <td>
                                            {order.currency} {item.unit_cost}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
                {order.approved_at &&
                    (!auth.user.matrix || auth.user.matrix.includes('procurement.receive')) &&
                    canManage &&
                    openLines.length > 0 && (
                        <ReceiveForm key={order.id + '-' + order.receipts.length} orderId={order.id} lines={openLines} requestKey={receiptKey} />
                    )}
                <section className="space-y-3">
                    <h2 className="font-semibold">Goods receipts and supplier bills</h2>
                    {!order.receipts.length && <p className="text-sm text-slate-500">No goods receipts yet.</p>}
                    {order.receipts.map((receipt) => (
                        <ReceiptCard
                            key={receipt.id + '-' + (receipt.bill?.payments.length ?? 'unbilled')}
                            receipt={receipt}
                            currency={order.currency}
                            canManage={canManage}
                            requestKey={paymentKey}
                        />
                    ))}
                </section>
            </div>
        </AdminLayout>
    );
}

function ReceiveForm({
    orderId,
    lines,
    requestKey,
}: {
    orderId: number;
    lines: { id: number; description: string; balance: number }[];
    requestKey: string;
}) {
    const [quantities, setQuantities] = useState<Record<number, string>>({});
    const form = useForm({ request_key: requestKey, reference: '', items: [] as { id: number; quantity: number }[] });

    return (
        <form
            className="admin-dash-card space-y-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    items: lines
                        .filter((line) => Number(quantities[line.id]) > 0)
                        .map((line) => ({ id: line.id, quantity: Number(quantities[line.id]) })),
                }));
                form.post(`/admin/procurement/orders/${orderId}/receive`, { preserveScroll: true });
            }}
        >
            <h2 className="font-semibold">Receive goods</h2>
            <label className="block text-sm">
                Supplier delivery reference
                <input
                    required
                    value={form.data.reference}
                    onChange={(e) => form.setData('reference', e.target.value)}
                    className="form-input w-full"
                />
            </label>
            {lines.map((line) => (
                <label key={line.id} className="flex items-center justify-between gap-3 text-sm">
                    <span>
                        {line.description} · up to {line.balance}
                    </span>
                    <input
                        type="number"
                        min="0"
                        max={line.balance}
                        step="0.01"
                        value={quantities[line.id] ?? ''}
                        onChange={(e) => setQuantities({ ...quantities, [line.id]: e.target.value })}
                        className="form-input w-28"
                    />
                </label>
            ))}
            <Errors errors={form.errors} />
            <button
                type="submit"
                disabled={form.processing || !lines.some((line) => Number(quantities[line.id]) > 0)}
                className="admin-dialog-btn admin-dialog-primary"
            >
                Record goods receipt
            </button>
        </form>
    );
}

function ReceiptCard({ receipt, currency, canManage, requestKey }: { receipt: Receipt; currency: string; canManage: boolean; requestKey: string }) {
    const { auth } = usePage<{ auth: { user: { matrix?: string[] | null; permissions: string[] } } }>().props;
    const canPay =
        (!auth.user.matrix || auth.user.matrix.includes('procurement.pay')) && canManage && auth.user.permissions.includes('payments.manage');
    const bill = useForm({ reference: '', total: '', due_date: '' });
    const pay = useForm({ request_key: requestKey, reference: '', amount: '', paid_at: '' });
    const net = receipt.items.reduce((sum, line) => sum + rounded(Number(line.quantity) * Number(line.unit_cost)), 0);
    const balance = receipt.bill
        ? rounded(Number(receipt.bill.total) - receipt.bill.payments.reduce((sum, payment) => sum + Number(payment.amount), 0))
        : 0;

    return (
        <article className="admin-dash-card space-y-3">
            <h3 className="font-semibold">
                {receipt.number} · {receipt.reference}
            </h3>
            <p className="text-sm">
                {receipt.bill ? 'Matched net value' : 'Expected net value'} {currency} {net.toFixed(2)}
            </p>
            {receipt.bill ? (
                <>
                    <p className="text-sm">
                        Supplier invoice {receipt.bill.reference} · balance {currency} {balance.toFixed(2)}
                    </p>
                    {receipt.bill.payments.map((payment) => (
                        <p key={payment.id} className="text-sm">
                            {payment.reference} · {currency} {payment.amount}
                        </p>
                    ))}
                    {canPay && balance > 0 && (
                        <form
                            className="grid gap-2 sm:grid-cols-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                pay.post(`/admin/procurement/bills/${receipt.bill?.id}/payments`, { preserveScroll: true });
                            }}
                        >
                            <label className="text-sm">
                                Payment reference
                                <input
                                    required
                                    value={pay.data.reference}
                                    onChange={(e) => pay.setData('reference', e.target.value)}
                                    className="form-input w-full"
                                />
                            </label>
                            <label className="text-sm">
                                Amount
                                <input
                                    type="number"
                                    required
                                    min="0.01"
                                    max={balance}
                                    step="0.01"
                                    value={pay.data.amount}
                                    onChange={(e) => pay.setData('amount', e.target.value)}
                                    className="form-input w-full"
                                />
                            </label>
                            <label className="text-sm">
                                Paid date
                                <input
                                    type="date"
                                    required
                                    value={pay.data.paid_at}
                                    onChange={(e) => pay.setData('paid_at', e.target.value)}
                                    className="form-input w-full"
                                />
                            </label>
                            <div className="sm:col-span-3">
                                <Errors errors={pay.errors} />
                                <button type="submit" disabled={pay.processing} className="admin-dialog-btn admin-dialog-primary">
                                    Record supplier payment
                                </button>
                            </div>
                        </form>
                    )}
                </>
            ) : (
                canManage &&
                (!auth.user.matrix || auth.user.matrix.includes('procurement.match')) && (
                    <form
                        className="grid gap-2 sm:grid-cols-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            bill.post(`/admin/procurement/receipts/${receipt.id}/bill`, { preserveScroll: true });
                        }}
                    >
                        <label className="text-sm">
                            Supplier invoice number
                            <input
                                required
                                value={bill.data.reference}
                                onChange={(e) => bill.setData('reference', e.target.value)}
                                className="form-input w-full"
                            />
                        </label>
                        <label className="text-sm">
                            Supplier invoice net amount
                            <input
                                type="number"
                                required
                                min="0.01"
                                step="0.01"
                                value={bill.data.total}
                                onChange={(e) => bill.setData('total', e.target.value)}
                                className="form-input w-full"
                            />
                        </label>
                        <label className="text-sm">
                            Due date
                            <input
                                type="date"
                                value={bill.data.due_date}
                                onChange={(e) => bill.setData('due_date', e.target.value)}
                                className="form-input w-full"
                            />
                        </label>
                        <div className="sm:col-span-3">
                            <Errors errors={bill.errors} />
                            <button type="submit" disabled={bill.processing} className="admin-dialog-btn admin-dialog-primary">
                                Match supplier bill
                            </button>
                        </div>
                    </form>
                )
            )}
        </article>
    );
}
