import { Head, Link } from '@inertiajs/react';
import {
    Page,
    PageHeader,
    ScoreBadge,
    statusLabel,
} from '@/components/prospectai/ui';

const COLUMNS = [
    'new',
    'audited',
    'qualified',
    'proposal_ready',
    'contacted',
    'replied',
    'meeting',
    'negotiation',
    'won',
    'lost',
];
type L = {
    id: number;
    business_name: string;
    city: string | null;
    lead_score: number;
    score_band?: string;
};

export default function Index({ pipeline }: { pipeline: Record<string, L[]> }) {
    return (
        <>
            <Head title="CRM" />
            <Page className="max-w-none">
                <PageHeader
                    eyebrow="Closing" title="CRM"
                    description="Posisi setiap lead di funnel. Ubah status dari halaman detail lead."
                />
                <div className="-mx-4 overflow-x-auto px-4 pb-2 md:mx-0 md:px-0">
                    <div className="flex gap-3">
                        {COLUMNS.map((s) => (
                            <section
                                key={s}
                                className="w-64 shrink-0 rounded-2xl border bg-muted/30 p-2.5"
                            >
                                <h2 className="mb-2 flex items-center justify-between px-1 text-xs font-medium text-muted-foreground">
                                    <span>{statusLabel(s)}</span>
                                    <span className="tabular-nums">
                                        {(pipeline[s] ?? []).length}
                                    </span>
                                </h2>
                                <div className="space-y-2">
                                    {(pipeline[s] ?? []).map((l) => (
                                        <Link
                                            key={l.id}
                                            href={`/leads/${l.id}`}
                                            className="block rounded-lg border bg-card p-2.5 text-sm hover:border-foreground/30"
                                        >
                                            <span className="block truncate font-medium">
                                                {l.business_name}
                                            </span>
                                            <span className="mt-1 flex items-center justify-between text-xs text-muted-foreground">
                                                <span className="truncate">
                                                    {l.city ?? '—'}
                                                </span>
                                                <ScoreBadge
                                                    score={l.lead_score}
                                                    band={
                                                        l.lead_score >= 80
                                                            ? 'high'
                                                            : l.lead_score >= 60
                                                              ? 'medium'
                                                              : l.lead_score >=
                                                                  40
                                                                ? 'low'
                                                                : 'not_qualified'
                                                    }
                                                />
                                            </span>
                                        </Link>
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                </div>
            </Page>
        </>
    );
}

Index.layout = { breadcrumbs: [{ title: 'CRM', href: '/crm' }] };
