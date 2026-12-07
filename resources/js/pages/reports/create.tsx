import { Head } from '@inertiajs/react';
import ReportForm from '@/components/reports/report-form';
import type { ReportFormOptions } from '@/types/reporting';

export default function CreateReport({
    options,
}: {
    options: ReportFormOptions;
}) {
    return (
        <>
            <Head title="New report" />
            <ReportForm options={options} />
        </>
    );
}

CreateReport.layout = {
    breadcrumbs: [
        {
            title: 'Reports',
            href: '/reports',
        },
        {
            title: 'New report',
            href: '/reports/create',
        },
    ],
};
