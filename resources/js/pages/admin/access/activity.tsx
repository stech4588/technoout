import AdminLayout from '@/layouts/admin-layout';
import { Head, Link } from '@inertiajs/react';
import './access.css';
type Event = { id: number; user_id: number; action: string; subject_type: string | null; subject_id: number | null; created_at: string };
export default function Activity({
    events,
    people,
}: {
    events: { data: Event[]; next_page_url: string | null; prev_page_url: string | null };
    people: Record<number, string>;
}) {
    return (
        <AdminLayout title="Activity log">
            <Head title="Activity log" />
            <div className="access-space">
                <div>
                    <h2>User activity</h2>
                    <p>Recorded actions by users of this company, newest first. Times use your local time zone.</p>
                </div>
                <div className="admin-dash-panel">
                    {events.data.map((e) => (
                        <div className="access-line border-b border-white/10 py-4" key={e.id}>
                            <div>
                                <strong className="capitalize">{e.action.replaceAll('.', ' / ').replaceAll('_', ' ')}</strong>
                                <p>
                                    {people[e.user_id]} · {e.subject_type?.split('\\').pop()} {e.subject_id ? '#' + e.subject_id : ''}
                                </p>
                            </div>
                            <time>{new Date(e.created_at).toLocaleString()}</time>
                        </div>
                    ))}
                    {!events.data.length && <p>No activity recorded yet.</p>}
                </div>
                <div className="access-line">
                    {events.prev_page_url && <Link href={events.prev_page_url}>Newer</Link>}
                    {events.next_page_url && <Link href={events.next_page_url}>Older</Link>}
                </div>
            </div>
        </AdminLayout>
    );
}
