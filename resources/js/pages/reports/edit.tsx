import { Head } from '@inertiajs/react';
import ReportForm from '@/components/reports/report-form';
import type { ReportDetail, ReportFormOptions } from '@/types/reporting';

export default function EditReport({
    report,
    options,
}: {
    report: ReportDetail;
    options: ReportFormOptions;
}) {
    return (
        <>
            <Head title={`Edit ${report.name}`} />
            <ReportForm options={options} report={report} />
        </>
    );
}

EditReport.layout = {
    breadcrumbs: [
        {
            title: 'Reports',
            href: '/reports',
        },
        {
            title: 'Edit report',
            href: '/reports',
        },
    ],
};
