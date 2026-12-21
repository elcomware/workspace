import { Head, Link } from '@inertiajs/react';
import { LayoutDashboard } from 'lucide-react';
export default function MissingWorkspacePage() {
    return (
        <div className="db-root">
            <Head title="Page not found" />
            <div className="db-row db-title">
                <h1>Page not found</h1>
                <div className="db-actions">
                    <Link href="/dashboard">
                        <LayoutDashboard size={16} />
                        Back to dashboard
                    </Link>
                </div>
            </div>
            <section className="db-box db-charts">
                <strong>404 · This workspace page is unavailable</strong>
                <p>
                    The link may be out of date, or the item may no longer be
                    shared with you. Use the sidebar or search to find another
                    page.
                </p>
            </section>
        </div>
    );
}
