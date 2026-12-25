import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

type Line = { id: number; description: string; ordered: number; fulfilled: number; invoiced: number };
type Invoice = { id: number; number: string; status: string; total: string; approved_at?: string | null; billing_key?: string | null };
type Props = {
    quotation: { id: number; number: string; customer_name: string; currency: string };
    lines: Line[];
    invoices: Invoice[];
    legacyInvoice: boolean;
    fulfilmentKey: string;
    invoiceKey: string;
};

function remaining(value: number, used: number) {
    return Math.max(0, Math.round((value - used) * 100) / 100);
}

export default function QuotationBilling({ quotation, lines, invoices, legacyInvoice, fulfilmentKey, invoiceKey }: Props) {
    return (
        <AdminLayout title={`Fulfilment and billing · ${quotation.number}`} backHref="/admin/invoices/billable" backLabel="Accepted quotations">
            <Head title={`Billing · ${quotation.number}`} />
            <div className="space-y-6">
                <p className="text-sm text-slate-600">{quotation.customer_name}</p>
                {legacyInvoice ? (
                    <p className="rounded-lg bg-amber-50 p-4 text-sm text-amber-900">A legacy invoice already covers this quotation.</p>
                ) : (
                    <>
                        <section className="overflow-x-auto rounded-xl border border-white/10 bg-[#101d31]">
                            <table className="w-full text-left text-sm">
                                <thead><tr className="border-b bg-[#17263e]">
                                    {['Item', 'Quoted', 'Fulfilled', 'Invoiced or drafted', 'Available to invoice'].map((heading) => (
                                        <th key={heading} scope="col" className="px-4 py-3">{heading}</th>
                                    ))}
                                </tr></thead>
                                <tbody>{lines.map((line) => (
                                    <tr key={line.id} className="border-b last:border-0">
                                        <th scope="row" className="px-4 py-3 font-medium">{line.description}</th>
                                        <td className="px-4 py-3">{line.ordered}</td>
                                        <td className="px-4 py-3">{line.fulfilled}</td>
                                        <td className="px-4 py-3">{line.invoiced}</td>
                                        <td className="px-4 py-3">{remaining(line.fulfilled, line.invoiced)}</td>
                                    </tr>
                                ))}</tbody>
                            </table>
                        </section>
                        <div className="grid gap-5 lg:grid-cols-2">
                            <QuantityForm key={'delivery-'+quotation.id+'-'+lines.map(line=>line.fulfilled).join('-')} quotationId={quotation.id} lines={lines} requestKey={fulfilmentKey} fulfilment />
                            <QuantityForm key={'invoice-'+quotation.id+'-'+lines.map(line=>line.invoiced).join('-')} quotationId={quotation.id} lines={lines} requestKey={invoiceKey} />
                        </div>
                    </>
                )}
                <section className="rounded-xl border border-white/10 bg-[#101d31] p-5">
                    <h2 className="mb-3 font-semibold">Linked invoices</h2>
                    {invoices.length === 0 && <p className="text-sm text-slate-600">No invoices yet.</p>}
                    <ul className="divide-y text-sm">
                        {invoices.map((invoice) => (
                            <li key={invoice.id} className="flex flex-wrap justify-between gap-2 py-3">
                                <Link href={`/admin/invoices/${invoice.id}/edit`} className="font-medium text-blue-300 hover:underline">{invoice.number}</Link>
                                <span>{quotation.currency} {invoice.total} · {invoice.status === 'draft' && invoice.approved_at ? 'Approved' : invoice.status}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AdminLayout>
    );
}

function QuantityForm({ quotationId, lines, requestKey, fulfilment = false }: {
    quotationId: number; lines: Line[]; requestKey: string; fulfilment?: boolean;
}) {
    const form = useForm({ request_key: requestKey, reference: '', items: [] as { quotation_item_id: number; quantity: number }[] });
    const [quantities, setQuantities] = useState<Record<number, string>>({});
    const choices = lines.map((line) => ({
        ...line, max: fulfilment ? remaining(line.ordered, line.fulfilled) : remaining(line.fulfilled, line.invoiced),
    })).filter((line) => line.max > 0);
    const title = fulfilment ? 'Record fulfilment' : 'Create draft invoice';

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            items: choices.filter((line) => Number(quantities[line.id]) > 0)
                .map((line) => ({ quotation_item_id: line.id, quantity: Number(quantities[line.id]) })),
        }));
        form.post(`/admin/quotations/${quotationId}/${fulfilment ? 'fulfilments' : 'invoice'}`, { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} className="space-y-4 rounded-xl border border-white/10 bg-[#101d31] p-5">
            <h2 className="font-semibold">{title}</h2>
            {choices.length === 0 && <p className="text-sm text-slate-600">No remaining quantities for this action.</p>}
            {fulfilment && choices.length > 0 && (
                <label className="block space-y-1 text-sm">
                    <span>Delivery or service completion reference</span>
                    <input required maxLength={100} value={form.data.reference} onChange={(event) => form.setData('reference', event.target.value)}
                        className="w-full rounded-lg border px-3 py-2" />
                </label>
            )}
            {choices.map((line) => (
                <label key={line.id} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span>{line.description} <span className="text-slate-500">(max {line.max})</span></span>
                    <input type="number" min="0" max={line.max} step="0.01" value={quantities[line.id] ?? ''}
                        onChange={(event) => setQuantities({ ...quantities, [line.id]: event.target.value })}
                        className="w-24 rounded-lg border px-2 py-1.5" />
                </label>
            ))}
            {Object.entries(form.errors).map(([key, error]) => (
                <p key={key} role="alert" className="text-sm text-red-300">{error}</p>
            ))}
            {choices.length > 0 && (
                <button type="submit" disabled={form.processing || !choices.some((line) => Number(quantities[line.id]) > 0)}
                    className="admin-dialog-btn admin-dialog-primary">{title}</button>
            )}
        </form>
    );
}
