import AdminLayout from '@/layouts/admin-layout';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

type Balance = { currency: string; account: string; debit: number; credit: number };
type Journal = { id: number; posting_date: string; source_type: string; event: string; reference: string; currency: string; lines: { id: number; account: string; debit_minor: number; credit_minor: number }[] };

export default function Ledger({ through, balances, entries, accounts }: {
    through: string;
    balances: Balance[];
    entries: { data: Journal[]; prev_page_url: string | null; next_page_url: string | null };
    accounts: Record<string, string>;
}) {
    const [date, setDate] = useState(through);
    const money = (minor: number) => (minor / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const currencies = [...new Set(balances.map((row) => row.currency))];

    return (
        <AdminLayout title="General ledger">
            <Head title="General ledger" />
            <div className="space-y-5">
                <form className="admin-dash-card flex flex-wrap items-end gap-3" onSubmit={(e) => {
                    e.preventDefault(); router.get('/admin/ledger', { through: date });
                }}>
                    <label className="text-sm">Postings through <input type="date" required value={date} onChange={(e) => setDate(e.target.value)} className="form-input" /></label>
                    <button type="submit" className="admin-dialog-btn admin-dialog-primary">Apply</button>
                </form>
                {!currencies.length && <p className="admin-dash-card">No ledger postings for this period.</p>}
                {currencies.map((currency) => {
                    const rows = balances.filter((row) => row.currency === currency);
                    return (
                        <section key={currency} className="admin-dash-card overflow-x-auto">
                            <h2 className="font-semibold">Trial balance · {currency}</h2>
                            <table className="mt-3 w-full text-left text-sm">
                                <thead><tr><th className="py-2">Account</th><th>Debit balance</th><th>Credit balance</th></tr></thead>
                                <tbody>{rows.map((row) => {
                                    const net = row.debit - row.credit;
                                    return <tr key={row.account} className="border-t border-slate-300/30">
                                        <td className="py-2">{row.account}</td><td>{money(Math.max(net, 0))}</td><td>{money(Math.max(-net, 0))}</td>
                                    </tr>;
                                })}</tbody>
                                <tfoot><tr className="border-t border-slate-400 font-semibold">
                                    <th className="py-2">Total</th>
                                    <td>{money(rows.reduce((sum, row) => sum + Math.max(row.debit - row.credit, 0), 0))}</td>
                                    <td>{money(rows.reduce((sum, row) => sum + Math.max(row.credit - row.debit, 0), 0))}</td>
                                </tr></tfoot>
                            </table>
                        </section>
                    );
                })}
                <section className="admin-dash-card space-y-3">
                    <h2 className="font-semibold">Journal entries</h2>
                    {entries.data.map((entry) => (
                        <details key={entry.id} className="border-t border-slate-300/30 pt-3">
                            <summary className="cursor-pointer text-sm">{entry.posting_date} · {entry.reference} · {entry.event}</summary>
                            <ul className="ml-4 mt-2 space-y-1 text-sm">{entry.lines.map((line) => (
                                <li key={line.id}>{accounts[line.account]} · {entry.currency} {money(line.debit_minor || line.credit_minor)} {line.debit_minor ? 'debit' : 'credit'}</li>
                            ))}</ul>
                        </details>
                    ))}
                    <div className="flex gap-4 text-sm">
                        {entries.prev_page_url && <Link href={entries.prev_page_url}>Previous</Link>}
                        {entries.next_page_url && <Link href={entries.next_page_url}>Next</Link>}
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}
