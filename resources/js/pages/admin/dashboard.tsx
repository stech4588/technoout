import AdminLayout from '@/layouts/admin-layout';
import { Head, Link } from '@inertiajs/react';
import { ArrowUpRight, FileText, Inbox, Layers, Package, Plus, Receipt, type LucideIcon } from 'lucide-react';

const icons: Record<string, LucideIcon> = {
    '/admin/inquiries': Inbox,
    '/admin/quotations': FileText,
    '/admin/invoices': Receipt,
    '/admin/products': Package,
};
type Row = {
    id: number;
    name?: string;
    customer_name?: string;
    number?: string;
    reference?: string;
    status?: string;
    quantity?: number;
    sku?: string;
};
type Props = {
    stats: { label: string; value: number; href: string }[];
    report: { currency: string; receivables?: number; received?: number; overdue?: number; sent?: number; accepted?: number };
    inquiries: Row[] | null;
    invoices: Row[] | null;
    topProducts: Row[] | null;
};
export default function Dashboard({ stats, report, inquiries, invoices, topProducts }: Props) {
    const money = (n: number) => report.currency + ' ' + Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 });
    const rate = report.sent ? Math.round((1000 * (report.accepted ?? 0)) / report.sent) / 10 : 0;
    return (
        <AdminLayout title="Dashboard">
            <Head title="Dashboard" />
            <div className="overview">
                <div className="overview-heading">
                    <h2>Business overview</h2>
                    {inquiries && (
                        <Link className="admin-primary-cta" href="/admin/inquiries/create">
                            <Plus size={16} />
                            New inquiry
                        </Link>
                    )}
                </div>
                <div className="overview-metrics">
                    {stats.map(({ href, label, value }) => {
                        const Icon = icons[href];
                        return (
                            <Link className="admin-dash-card" key={href} href={href}>
                                <span>
                                    <Icon size={19} />
                                </span>
                                <ArrowUpRight size={16} />
                                <strong>{value.toLocaleString()}</strong>
                                {label}
                            </Link>
                        );
                    })}
                </div>
                <div className="overview-detail">
                    {(report.receivables !== undefined || report.received !== undefined) && (
                        <section className="admin-dash-panel cash">
                            <svg aria-hidden="true" viewBox="0 0 600 220" preserveAspectRatio="none">
                                {Array.from({ length: 38 }, (_, i) => (
                                    <path
                                        key={i}
                                        d={`M 0 ${190 + i * 2} C 240 ${250 - i * 5}, 335 ${-60 + i * 10}, 635 ${145 - i * 4}`}
                                        stroke={`hsl(${180 + i * 1.4} 95% 70% / .55)`}
                                        fill="none"
                                        strokeWidth=".9"
                                    />
                                ))}
                            </svg>
                            {report.receivables !== undefined && (
                                <Link href="/admin/invoices">
                                    Outstanding receivables<strong>{money(report.receivables)}</strong>
                                </Link>
                            )}
                            <div>
                                {report.received !== undefined && (
                                    <Link href="/admin/payments">
                                        Received this month<b>{money(report.received)}</b>
                                    </Link>
                                )}
                                {report.overdue !== undefined && (
                                    <Link href="/admin/invoices">
                                        Overdue invoices<b>{report.overdue}</b>
                                    </Link>
                                )}
                            </div>
                        </section>
                    )}
                    {report.sent !== undefined && (
                        <section className="admin-dash-panel conversion">
                            <h2>Quotation conversion</h2>
                            <div>
                                <div className="ratio" style={{ background: 'conic-gradient(#53ddc7 ' + rate + '%,#243552 0)' }}>
                                    <strong>{report.sent ? rate + '%' : '—'}</strong>
                                </div>
                                <div className="ratio-key">
                                    <p>
                                        Accepted <b>{report.accepted}</b>
                                    </p>
                                    <p>
                                        Other sent <b>{report.sent - (report.accepted ?? 0)}</b>
                                    </p>
                                    <Link href="/admin/quotations">
                                        View quotations <ArrowUpRight size={14} />
                                    </Link>
                                </div>
                            </div>
                        </section>
                    )}
                </div>
                <div className="overview-panels">
                    {inquiries && (
                        <Panel title="Latest inquiries" href="/admin/inquiries" rows={inquiries} empty="New customer inquiries will appear here." />
                    )}
                    {invoices && <Panel title="Latest invoices" href="/admin/invoices" rows={invoices} empty="Invoices appear here once created." />}
                    {topProducts && (
                        <Panel
                            title="Top products by accepted quantity"
                            href="/admin/quotations"
                            rows={topProducts}
                            empty="No accepted quotation items yet."
                        />
                    )}
                </div>
                {!stats.length && report.received === undefined && <p>Use the navigation to open your assigned modules.</p>}
            </div>
        </AdminLayout>
    );
}
function Panel({ title, rows, href, empty }: { title: string; rows: Row[]; href: string; empty: string }) {
    return (
        <section className="admin-dash-panel activity">
            <h2>
                {title}
                <Link href={href}>
                    View all <ArrowUpRight size={14} />
                </Link>
            </h2>
            {!rows.length && (
                <div className="blank-panel">
                    <Layers size={23} />
                    {empty}
                </div>
            )}
            {rows.map((r) => (
                <Link key={r.id} href={r.quantity != null ? href : href + '/' + r.id + '/edit'}>
                    <span>
                        {r.name || r.customer_name}
                        <small>{r.reference || r.number || r.sku}</small>
                    </span>
                    <span className="state-tag" data-state={r.status}>
                        {r.status?.replaceAll('_', ' ') ?? Number(r.quantity).toLocaleString()}
                    </span>
                </Link>
            ))}
        </section>
    );
}
