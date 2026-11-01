import { Head, Link } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    Search,
    Sparkles,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import {
    ButtonLink,
    Card,
    EmptyState,
    Page,
    PageHeader,
    ScoreBadge,
    Stat,
    StatusPill,
    rupiah,
    statusLabel,
} from '@/components/prospectai/ui';

type Prospect = {
    id: number;
    business_name: string;
    category: string | null;
    city: string | null;
    website_url: string | null;
    phone: string | null;
    lead_score: number;
    score_band: string;
    status: string;
};
type Check = { key: string; label: string; ok: boolean; hint: string };
type Props = {
    metrics: {
        leads: number;
        newThisWeek: number;
        hot: number;
        withContact: number;
        proposals: number;
        pendingApproval: number;
        sent: number;
        openValue: number;
        wonValue: number;
    };
    goal: {
        target: number;
        minimum: number;
        found: number;
        audited: number;
        contactable: number;
    };
    topProspects: Prospect[];
    pipeline: Record<string, number>;
    readiness: Check[];
};

const ORDER = [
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

export default function Overview({
    metrics,
    goal,
    topProspects,
    pipeline,
    readiness,
}: Props) {
    const pending = readiness.filter((r) => !r.ok);
    const max = Math.max(1, ...ORDER.map((s) => pipeline[s] ?? 0));

    return (
        <>
            <Head title="Overview" />
            <Page>
                <PageHeader
                    title="Overview"
                    description="Temukan bisnis yang butuh jasa Anda, urutkan berdasarkan peluang, lalu kirim penawaran."
                    actions={
                        <ButtonLink href="/discovery">
                            <Search className="size-4" /> Cari bisnis
                        </ButtonLink>
                    }
                />


                <section className="relative overflow-hidden rounded-2xl border bg-gradient-to-br from-primary/[0.07] via-card to-card p-5 md:p-6">
                    <div className="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
                        <div className="max-w-md">
                            <p className="text-xs font-medium tracking-wide text-primary uppercase">
                                Langkah awal
                            </p>
                            <h2 className="mt-1 text-lg font-semibold tracking-tight">
                                {goal.found >= goal.target
                                    ? 'Target tercapai — saatnya kirim penawaran'
                                    : `Kumpulkan ${goal.minimum}–${goal.target} calon klien pertama`}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Tempel URL website bisnis di Discover, lalu
                                sistem meng-crawl dan menilai peluangnya
                                secara otomatis.
                            </p>
                            <div className="mt-4 flex flex-wrap gap-2">
                                <ButtonLink href="/discovery">
                                    <Search className="size-4" /> Mulai crawling
                                </ButtonLink>
                                <ButtonLink href="/leads" variant="ghost">
                                    Lihat leads
                                </ButtonLink>
                            </div>
                        </div>
                        <div className="w-full md:max-w-xs">
                            <div className="flex items-baseline justify-between">
                                <span className="text-3xl font-semibold tabular-nums">
                                    {Math.min(goal.found, goal.target)}
                                    <span className="text-base font-normal text-muted-foreground">
                                        /{goal.target}
                                    </span>
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    minimal {goal.minimum}
                                </span>
                            </div>
                            <div className="relative mt-2 h-2 rounded-full bg-muted">
                                <div
                                    className="h-full rounded-full bg-primary transition-all"
                                    style={{
                                        width: `${Math.min(100, (goal.found / goal.target) * 100)}%`,
                                    }}
                                />
                                <span
                                    className="absolute top-1/2 h-3.5 w-px -translate-y-1/2 bg-foreground/30"
                                    style={{
                                        left: `${(goal.minimum / goal.target) * 100}%`,
                                    }}
                                />
                            </div>
                            <dl className="mt-3 grid grid-cols-3 gap-2 text-xs">
                                {[
                                    ['Ditemukan', goal.found],
                                    ['Teraudit', goal.audited],
                                    ['Ada kontak', goal.contactable],
                                ].map(([k, v]) => (
                                    <div key={k}>
                                        <dt className="text-muted-foreground">
                                            {k}
                                        </dt>
                                        <dd className="text-sm font-medium tabular-nums">
                                            {v}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    </div>
                </section>

                {pending.length > 0 && (
                    <Card
                        title={`Persiapan (${readiness.length - pending.length}/${readiness.length} siap)`}
                    >
                        <ul className="grid gap-2 sm:grid-cols-2">
                            {readiness.map((r) => (
                                <li
                                    key={r.key}
                                    className="flex items-start gap-2 text-sm"
                                >
                                    {r.ok ? (
                                        <CircleCheck className="mt-0.5 size-4 shrink-0 text-teal-600" />
                                    ) : (
                                        <CircleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                    )}
                                    <span>
                                        <span
                                            className={
                                                r.ok
                                                    ? 'text-muted-foreground'
                                                    : 'font-medium'
                                            }
                                        >
                                            {r.label}
                                        </span>
                                        {!r.ok && (
                                            <span className="block text-xs text-muted-foreground">
                                                {r.hint}
                                            </span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Stat
                        label="Total lead"
                        value={metrics.leads}
                        hint={`+${metrics.newThisWeek} minggu ini`}
                        icon={Users}
                    />
                    <Stat
                        label="Prospek menjanjikan"
                        value={metrics.hot}
                        hint="skor menengah–tinggi"
                        icon={Sparkles}
                    />
                    <Stat
                        label="Nilai pipeline"
                        value={rupiah(metrics.openValue)}
                        hint={`Menang: ${rupiah(metrics.wonValue)}`}
                        icon={Wallet}
                    />
                    <Stat
                        label="Penawaran"
                        value={metrics.proposals}
                        hint={`${metrics.pendingApproval} draft menunggu`}
                        icon={TrendingUp}
                    />
                </div>

                <div className="grid gap-6 lg:grid-cols-5">
                    <Card
                        className="lg:col-span-3"
                        title="Prospek teratas untuk dihubungi"
                        action={
                            <Link
                                href="/leads"
                                className="text-xs text-muted-foreground hover:text-foreground"
                            >
                                Lihat semua
                            </Link>
                        }
                    >
                        {topProspects.length === 0 ? (
                            <EmptyState
                                title="Belum ada lead"
                                description="Mulai dengan mencari bisnis berdasarkan kategori dan kota."
                                action={
                                    <ButtonLink href="/discovery">
                                        Cari bisnis
                                    </ButtonLink>
                                }
                            />
                        ) : (
                            <ul className="-my-2 divide-y">
                                {topProspects.map((p) => (
                                    <li key={p.id}>
                                        <Link
                                            href={`/leads/${p.id}`}
                                            className="flex items-center justify-between gap-3 py-3"
                                        >
                                            <span className="min-w-0">
                                                <span className="block truncate text-sm font-medium">
                                                    {p.business_name}
                                                </span>
                                                <span className="block truncate text-xs text-muted-foreground">
                                                    {[
                                                        p.category?.replace(
                                                            /_/g,
                                                            ' ',
                                                        ),
                                                        p.city,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                    {!p.website_url &&
                                                        ' · tanpa website'}
                                                </span>
                                            </span>
                                            <ScoreBadge
                                                score={p.lead_score}
                                                band={p.score_band}
                                            />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <Card className="lg:col-span-2" title="Funnel">
                        <ul className="space-y-2.5">
                            {ORDER.map((s) => {
                                const n = pipeline[s] ?? 0;
                                return (
                                    <li key={s} className="text-sm">
                                        <div className="mb-1 flex justify-between">
                                            <span className="text-muted-foreground">
                                                {statusLabel(s)}
                                            </span>
                                            <span className="tabular-nums">
                                                {n}
                                            </span>
                                        </div>
                                        <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                            <div
                                                className="h-full rounded-full bg-primary/70"
                                                style={{
                                                    width: `${(n / max) * 100}%`,
                                                }}
                                            />
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </Card>
                </div>
            </Page>
        </>
    );
}

Overview.layout = { breadcrumbs: [{ title: 'Overview', href: '/overview' }] };
