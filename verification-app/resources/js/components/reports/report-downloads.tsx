import { Download } from 'lucide-react';
import { download } from '@/routes/reports';

/**
 * CSV and PDF downloads of a report, for admins. The files hold counts,
 * never patient details, and every download is audited.
 */
export function ReportDownloads({
    report,
    query,
}: {
    report: 'productivity' | 'monthly' | 'insurance-companies';
    query: Record<string, string>;
}) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            {(['csv', 'pdf'] as const).map((format) => (
                <a
                    key={format}
                    href={download(report, { query: { ...query, format } }).url}
                    className="inline-flex min-h-10 items-center gap-1.5 rounded-md border border-input bg-card px-3 text-sm font-semibold hover:bg-secondary"
                >
                    <Download className="size-4" aria-hidden="true" />
                    Download {format.toUpperCase()}
                </a>
            ))}
        </div>
    );
}
