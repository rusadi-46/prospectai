import { Head, Link } from '@inertiajs/react';
import {
    Card,
    EmptyState,
    Page,
    PageHeader,
    StatusPill,
    rupiah,
} from '@/components/prospectai/ui';

type P = {
    id: number;
    proposal_number: string;
    title: string;
    status: string;
    total_amount: string;
    currency: string;
    created_at: string;
    lead?: { id: number; business_name: string };
};

export default function Index({
    proposals,
}: {
    proposals: {
        data: P[];
        links: { url: string | null; label: string; active: boolean }[];
    };
}) {
    return (
        <>
            <Head title="Proposals" />
            <Page>
                <PageHeader
                    title="Proposals"
                    description="Draft penawaran. Tinjau dan setujui sebelum dikirim ke calon klien."
                />
                {proposals.data.length === 0 ? (
                    <EmptyState
                        title="Belum ada proposal"
                        description="Buka detail lead lalu pilih “Buat proposal”."
                    />
                ) : (
                    <Card className="[&>div]:p-0">
                        <ul className="divide-y">
                            {proposals.data.map((p) => (
                                <li key={p.id}>
                                    <Link
                                        href={`/proposals/${p.id}`}
                                        className="flex flex-col gap-1 px-4 py-3 hover:bg-muted/30 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <span className="min-w-0">
                                            <span className="block truncate text-sm font-medium">
                                                {p.lead?.business_name ??
                                                    p.title}
                                            </span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {p.proposal_number}
                                            </span>
                                        </span>
                                        <span className="flex items-center gap-3 text-sm">
                                            <span className="text-muted-foreground tabular-nums">
                                                {Number(p.total_amount) > 0
                                                    ? rupiah(p.total_amount)
                                                    : 'Harga belum diatur'}
                                            </span>
                                            <StatusPill status={p.status} />
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
            </Page>
        </>
    );
}

Index.layout = { breadcrumbs: [{ title: 'Proposals', href: '/proposals' }] };
