import { Head, Link, router, usePage } from "@inertiajs/react";
import { useLocale } from "@/lib/i18n";
import {
    CircleAlert,
    CircleCheck,
    Search,
    Sparkles,
    TrendingUp,
    Users,
    Wallet,
} from "lucide-react";
import {
    ButtonLink,
    Card,
    EmptyState,
    Page,
    PageHeader,
    ScoreBadge,
    Stat,
    StatStrip,
    StatusPill,
    rupiah,
    statusLabel,
} from "@/components/prospectai/ui";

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
type FollowUp = {
    id: number;
    lead_id: number;
    type: string;
    title: string;
    description: string | null;
    due_at: string;
    lead: { id: number; business_name: string; phone: string | null } | null;
};
type ClientActivity = {
    id: number;
    lead_id: number;
    type: string;
    title: string;
    description: string | null;
    occurred_at: string;
    business_name: string;
};
const ACTIVITY_TONE: Record<string, string> = {
    proposal_accept: "bg-emerald-500",
    proposal_call: "bg-brand",
    proposal_question: "bg-amber-500",
    proposal_decline: "bg-rose-500",
    proposal_viewed: "bg-sky-500",
    inbound_audit: "bg-violet-500",
};
const when = (iso: string) =>
    new Intl.DateTimeFormat("id-ID", {
        day: "numeric",
        month: "short",
        hour: "2-digit",
        minute: "2-digit",
    }).format(new Date(iso));

type Props = {
    followUps: FollowUp[];
    clientActivity: ClientActivity[];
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
    "new",
    "audited",
    "qualified",
    "proposal_ready",
    "contacted",
    "replied",
    "meeting",
    "negotiation",
    "won",
    "lost",
];

export default function Overview({
    followUps,
    clientActivity,
    metrics,
    goal,
    topProspects,
    pipeline,
    readiness,
}: Props) {
    const pending = readiness.filter((r) => !r.ok);
    const max = Math.max(1, ...ORDER.map((s) => pipeline[s] ?? 0));

    const { auth } = usePage<{ auth?: { user?: { name?: string } } }>().props;
    const first = (auth?.user?.name ?? "").split(" ")[0];
    const locale = useLocale();
    const hour = new Date().getHours();
    const greet =
        hour < 11
            ? "Selamat pagi"
            : hour < 15
              ? "Selamat siang"
              : hour < 19
                ? "Selamat sore"
                : "Selamat malam";
    const done = Math.min(goal.found, goal.target);
    const steps = [
        {
            n: "01",
            t: "Tempel URL",
            d: "Masukkan website calon klien di Discover.",
            ok: goal.found > 0,
        },
        {
            n: "02",
            t: "Crawl & audit",
            d: "Sistem membaca halaman dan menilai peluangnya.",
            ok: goal.audited > 0,
        },
        {
            n: "03",
            t: "Kirim penawaran",
            d: "Buat proposal dan draf email dari hasil audit.",
            ok: metrics.proposals > 0,
        },
    ];

    return (
        <>
            <Head title="Overview" />
            <Page>
                <header className="flex flex-col gap-2">
                    <p className="eyebrow">
                        {new Date().toLocaleDateString(
                            locale === "en" ? "en-GB" : "id-ID",
                            {
                                weekday: "long",
                                day: "numeric",
                                month: "long",
                            },
                        )}
                    </p>
                    <h1 className="font-display text-[2.2rem] leading-[1.1] md:text-[2.9rem]">
                        {greet}
                        {first && (
                            <>
                                , <span className="text-brand">{first}</span>
                            </>
                        )}
                        .
                    </h1>
                </header>

                <section className="relative grid grid-cols-1 overflow-hidden rounded-2xl border border-brand/15 bg-hero text-hero-foreground lg:grid-cols-[1.25fr_1fr]">
                    <div
                        aria-hidden
                        className="pointer-events-none absolute -top-24 -right-16 size-80 rounded-full bg-brand/15 blur-3xl"
                    />
                    <div className="relative flex flex-col justify-between gap-8 p-7 md:p-10">
                        <div>
                            <p className="eyebrow !text-hero-foreground/60">
                                Misi awal
                            </p>
                            <h2 className="font-display mt-3 max-w-md text-[1.7rem] leading-[1.15] md:text-[2rem]">
                                {goal.found >= goal.target
                                    ? "Target tercapai. Saatnya mengirim penawaran."
                                    : `Temukan ${goal.minimum}–${goal.target} calon klien pertama Anda.`}
                            </h2>
                            <p className="mt-3 max-w-md text-[0.95rem] leading-relaxed text-hero-foreground/70">
                                Tulis jenis bisnis dan kotanya. Claude mencari
                                websitenya, sistem mengaudit dan menilai, lalu
                                Anda fokus pada yang paling menjanjikan.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link
                                href="/discovery"
                                className="inline-flex h-10 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-semibold text-white transition-[filter] hover:brightness-110"
                            >
                                <Search className="size-4" /> Cari bisnis
                            </Link>
                            <Link
                                href="/leads"
                                className="inline-flex h-10 items-center gap-2 rounded-lg border border-hero-foreground/25 px-4 text-sm font-medium transition-colors hover:bg-hero-foreground/10"
                            >
                                Lihat leads
                            </Link>
                        </div>
                    </div>
                    <div className="relative border-t border-hero-foreground/15 p-7 md:p-10 lg:border-t-0 lg:border-l">
                        <p className="eyebrow !text-hero-foreground/60">
                            Progres
                        </p>
                        <div className="font-display mt-3 flex items-baseline gap-2 leading-none">
                            <span className="text-[4.5rem] tabular-nums">
                                {done}
                            </span>
                            <span className="text-2xl text-hero-foreground/50">
                                / {goal.target}
                            </span>
                        </div>
                        <div
                            className="mt-5 grid grid-cols-10 gap-1.5"
                            role="img"
                            aria-label={`${done} dari ${goal.target} calon klien`}
                        >
                            {Array.from({ length: goal.target }).map((_, i) => (
                                <span
                                    key={i}
                                    className={
                                        i < done
                                            ? "h-1.5 rounded-full bg-brand"
                                            : i < goal.minimum
                                              ? "h-1.5 rounded-full bg-hero-foreground/30"
                                              : "h-1.5 rounded-full bg-hero-foreground/15"
                                    }
                                />
                            ))}
                        </div>
                        <p className="mt-2 text-xs text-hero-foreground/60">
                            {`Minimal ${goal.minimum} untuk mulai outreach`}
                        </p>
                        <dl className="mt-6 grid grid-cols-3 gap-4 border-t border-hero-foreground/15 pt-5">
                            {[
                                ["Ditemukan", goal.found],
                                ["Teraudit", goal.audited],
                                ["Ada kontak", goal.contactable],
                            ].map(([k, v]) => (
                                <div key={k}>
                                    <dd className="font-display text-2xl leading-none tabular-nums">
                                        {v}
                                    </dd>
                                    <dt className="mt-1.5 text-xs text-hero-foreground/60">
                                        {k}
                                    </dt>
                                </div>
                            ))}
                        </dl>
                    </div>
                </section>

                <ol className="grid grid-cols-1 gap-px overflow-hidden rounded-xl border border-border/80 bg-border/80 md:grid-cols-3">
                    {steps.map((st) => (
                        <li key={st.n} className="flex gap-4 bg-card p-5">
                            <span
                                className={`font-display text-2xl leading-none ${st.ok ? "text-brand" : "text-muted-foreground/50"}`}
                            >
                                {st.n}
                            </span>
                            <span>
                                <span className="flex items-center gap-1.5 text-sm font-semibold">
                                    {st.t}
                                    {st.ok && (
                                        <CircleCheck className="size-3.5 text-teal-600" />
                                    )}
                                </span>
                                <span className="mt-1 block text-[0.8125rem] leading-snug text-muted-foreground">
                                    {st.d}
                                </span>
                            </span>
                        </li>
                    ))}
                </ol>

                <StatStrip>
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
                </StatStrip>

                {(followUps.length > 0 || clientActivity.length > 0) && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <Card
                            title={`Follow-up hari ini · ${followUps.length}`}
                        >
                            {followUps.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Tidak ada follow-up yang jatuh tempo.
                                </p>
                            ) : (
                                <ul className="-my-2 divide-y">
                                    {followUps.map((t) => (
                                        <li
                                            key={t.id}
                                            className="flex items-start justify-between gap-3 py-2.5 text-sm"
                                        >
                                            <span className="min-w-0">
                                                <Link
                                                    href={`/leads/${t.lead_id}`}
                                                    className="block truncate font-medium hover:underline"
                                                >
                                                    {t.lead?.business_name ??
                                                        "Lead"}
                                                </Link>
                                                <span className="block text-xs text-muted-foreground">
                                                    {`${t.title} · ${when(t.due_at)}`}
                                                </span>
                                            </span>
                                            <button
                                                type="button"
                                                className="shrink-0 rounded-md border px-2 py-1 text-xs hover:bg-accent"
                                                onClick={() =>
                                                    router.patch(
                                                        `/sales/tasks/${t.id}/done`,
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                Selesai
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                        <Card title="Aktivitas klien terbaru">
                            {clientActivity.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada klien yang membuka proposal atau
                                    meminta audit.
                                </p>
                            ) : (
                                <ul className="-my-2 divide-y">
                                    {clientActivity.map((a) => (
                                        <li
                                            key={a.id}
                                            className="flex items-start gap-3 py-2.5 text-sm"
                                        >
                                            <span
                                                className={`mt-1.5 size-2 shrink-0 rounded-full ${ACTIVITY_TONE[a.type] ?? "bg-muted-foreground"}`}
                                            />
                                            <span className="min-w-0">
                                                <Link
                                                    href={`/leads/${a.lead_id}`}
                                                    className="block truncate font-medium hover:underline"
                                                >
                                                    {a.business_name}
                                                </Link>
                                                <span className="block text-xs text-muted-foreground">
                                                    {`${a.title} · ${when(a.occurred_at)}`}
                                                </span>
                                                {a.description &&
                                                    a.type !==
                                                        "proposal_viewed" && (
                                                        <span className="mt-0.5 block truncate text-xs">
                                                            {a.description}
                                                        </span>
                                                    )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-5">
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
                                                            " ",
                                                        ),
                                                        p.city,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(" · ") || "—"}
                                                    {!p.website_url &&
                                                        " · tanpa website"}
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
                                                className="h-full rounded-full bg-brand/70"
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

                {pending.length > 0 && (
                    <Card
                        title={`Persiapan · ${readiness.length - pending.length} dari ${readiness.length} siap`}
                    >
                        <ul className="grid grid-cols-1 gap-x-8 gap-y-3 sm:grid-cols-2">
                            {readiness.map((r) => (
                                <li
                                    key={r.key}
                                    className="flex items-start gap-2.5 text-sm"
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
                                                    ? "text-muted-foreground"
                                                    : "font-medium"
                                            }
                                        >
                                            {r.label}
                                        </span>
                                        {(!r.ok || r.key === "ai") && (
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
            </Page>
        </>
    );
}

Overview.layout = { breadcrumbs: [{ title: "Overview", href: "/overview" }] };
