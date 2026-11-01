import { Head, Link, router } from '@inertiajs/react';
import {
    ExternalLink,
    Globe,
    Mail,
    MapPin,
    MessageCircle,
    Phone,
    RefreshCw,
    Sparkles,
} from 'lucide-react';
import { useState } from 'react';
import {
    Card,
    EmptyState,
    Page,
    PageHeader,
    ScoreBadge,
    StatusPill,
    btn,
    field,
    rupiah,
    statusLabel,
    whatsappUrl,
} from '@/components/prospectai/ui';

type Finding = {
    id: number;
    severity: string;
    title: string;
    recommendation: string | null;
};
type Lead = {
    id: number;
    business_name: string;
    category: string | null;
    city: string | null;
    address: string | null;
    website_url: string | null;
    phone: string | null;
    email: string | null;
    business_rating: string | null;
    lead_score: number;
    score_band: string;
    status: string;
    last_crawled_at: string | null;
    source_metadata: {
        fit_reasons?: string[];
        maps_url?: string | null;
        user_rating_count?: number | null;
    } | null;
    contacts: {
        id: number;
        email: string;
        is_primary: boolean;
        contact_type: string;
    }[];
    audits: {
        id: number;
        overall_score: number;
        audited_at: string | null;
        findings: Finding[];
    }[];
    proposals: {
        id: number;
        proposal_number: string;
        title: string;
        status: string;
        total_amount: string;
        currency: string;
    }[];
    activities: { id: number; title: string; occurred_at: string | null }[];
};
type Rec = {
    id: number;
    title: string;
    reason: string | null;
    priority: string;
    opportunity_score: number;
    service_key: string;
};
type Props = { lead: Lead; recommendations: Rec[]; statuses: string[] };

const SEV: Record<string, string> = {
    critical: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    high: 'bg-orange-500/10 text-orange-700 dark:text-orange-300',
    medium: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    low: 'bg-muted text-muted-foreground',
    info: 'bg-muted text-muted-foreground',
};
const SEV_ORDER = ['critical', 'high', 'medium', 'low', 'info'];
const fmtDate = (d: string | null) =>
    d
        ? new Date(d).toLocaleString('id-ID', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '—';

export default function Show({ lead, recommendations, statuses }: Props) {
    const [busy, setBusy] = useState<string | null>(null);
    const post = (url: string, key: string) =>
        router.post(
            url,
            {},
            {
                onStart: () => setBusy(key),
                onFinish: () => setBusy(null),
                preserveScroll: true,
            },
        );

    const audit = lead.audits[0];
    const findings = audit
        ? [...audit.findings]
              .sort(
                  (a, b) =>
                      SEV_ORDER.indexOf(a.severity) -
                      SEV_ORDER.indexOf(b.severity),
              )
              .slice(0, 8)
        : [];
    const topIssue = findings[0]?.title;
    const pitch = `Halo, saya melihat ${lead.business_name}${lead.website_url ? ` dan sempat mengecek website ${lead.website_url.replace(/^https?:\/\//, '')}` : ' dan belum menemukan websitenya'}. ${topIssue ? `Ada beberapa peluang perbaikan, misalnya: ${topIssue}. ` : 'Ada beberapa peluang yang bisa membantu mendatangkan lebih banyak pelanggan. '}Boleh saya kirimkan ringkasannya?`;
    const wa = whatsappUrl(lead.phone, pitch);
    const reasons = lead.source_metadata?.fit_reasons ?? [];
    const mapsUrl = lead.source_metadata?.maps_url;

    return (
        <>
            <Head title={lead.business_name} />
            <Page>
                <PageHeader
                    title={lead.business_name}
                    description={
                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            {[lead.category?.replace(/_/g, ' '), lead.city]
                                .filter(Boolean)
                                .join(' · ')}
                            <StatusPill status={lead.status} />
                        </span>
                    }
                    actions={
                        <>
                            {wa && (
                                <a
                                    href={wa}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className={btn('primary')}
                                >
                                    <MessageCircle className="size-4" />{' '}
                                    WhatsApp
                                </a>
                            )}
                            <button
                                className={btn(wa ? 'ghost' : 'primary')}
                                disabled={busy === 'proposal'}
                                onClick={() =>
                                    post(
                                        `/leads/${lead.id}/proposals/generate`,
                                        'proposal',
                                    )
                                }
                            >
                                <Sparkles className="size-4" />{' '}
                                {busy === 'proposal'
                                    ? 'Membuat…'
                                    : 'Buat proposal'}
                            </button>
                        </>
                    }
                />

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Card
                            title="Skor kecocokan"
                            action={
                                <ScoreBadge
                                    score={lead.lead_score}
                                    band={lead.score_band}
                                />
                            }
                        >
                            {reasons.length ? (
                                <ul className="list-disc space-y-1.5 pl-4 text-sm">
                                    {reasons.map((r, i) => (
                                        <li key={i}>{r}</li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada penjelasan skor. Jalankan
                                    penilaian ulang.
                                </p>
                            )}
                            <p className="mt-3 text-xs text-muted-foreground">
                                Skor adalah estimasi kecocokan berdasarkan data
                                publik, bukan prediksi bahwa bisnis ini akan
                                membeli.
                            </p>
                            <button
                                className={btn('ghost') + ' mt-3'}
                                onClick={() =>
                                    post(`/leads/${lead.id}/rescore`, 'rescore')
                                }
                                disabled={busy === 'rescore'}
                            >
                                <RefreshCw className="size-4" /> Nilai ulang
                            </button>
                        </Card>

                        <Card
                            title="Audit website"
                            action={
                                lead.website_url && (
                                    <button
                                        className={btn('ghost')}
                                        disabled={busy === 'crawl'}
                                        onClick={() =>
                                            post(
                                                `/leads/${lead.id}/crawl`,
                                                'crawl',
                                            )
                                        }
                                    >
                                        {audit
                                            ? 'Audit ulang'
                                            : 'Jalankan audit'}
                                    </button>
                                )
                            }
                        >
                            {!lead.website_url ? (
                                <EmptyState
                                    title="Tidak ada website"
                                    description="Ini peluang: tawarkan pembuatan website dan SEO lokal."
                                />
                            ) : !audit ? (
                                <EmptyState
                                    title="Belum diaudit"
                                    description="Jalankan audit agar temuan dan rekomendasi layanan muncul. Pastikan queue worker aktif."
                                />
                            ) : (
                                <>
                                    <p className="text-sm">
                                        <span className="text-2xl font-semibold tabular-nums">
                                            {audit.overall_score}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            / 100 · {fmtDate(audit.audited_at)}
                                        </span>
                                    </p>
                                    <ul className="mt-3 divide-y">
                                        {findings.map((f) => (
                                            <li
                                                key={f.id}
                                                className="flex gap-3 py-2.5 text-sm"
                                            >
                                                <span
                                                    className={`mt-0.5 h-fit rounded px-1.5 py-0.5 text-[11px] font-medium uppercase ${SEV[f.severity] ?? SEV.info}`}
                                                >
                                                    {f.severity}
                                                </span>
                                                <span>
                                                    <span className="block">
                                                        {f.title}
                                                    </span>
                                                    {f.recommendation && (
                                                        <span className="block text-xs text-muted-foreground">
                                                            {f.recommendation}
                                                        </span>
                                                    )}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            )}
                        </Card>

                        {recommendations.length > 0 && (
                            <Card title="Layanan yang bisa ditawarkan">
                                <ul className="divide-y">
                                    {recommendations.map((r) => (
                                        <li
                                            key={r.id}
                                            className="py-2.5 text-sm"
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-medium">
                                                    {r.title}
                                                </span>
                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                    {r.opportunity_score}/100
                                                </span>
                                            </div>
                                            {r.reason && (
                                                <p className="text-xs text-muted-foreground">
                                                    {r.reason}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        )}

                        <Card title="Proposal">
                            {lead.proposals.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada proposal.
                                </p>
                            ) : (
                                <ul className="divide-y">
                                    {lead.proposals.map((p) => (
                                        <li key={p.id}>
                                            <Link
                                                href={`/proposals/${p.id}`}
                                                className="flex items-center justify-between gap-3 py-2.5 text-sm hover:underline"
                                            >
                                                <span className="truncate">
                                                    {p.proposal_number}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {statusLabel(p.status)} ·{' '}
                                                    {rupiah(p.total_amount)}
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card title="Kontak">
                            <ul className="space-y-2.5 text-sm">
                                {lead.phone && (
                                    <li className="flex items-center gap-2">
                                        <Phone className="size-4 text-muted-foreground" />
                                        <a
                                            href={`tel:${lead.phone}`}
                                            className="hover:underline"
                                        >
                                            {lead.phone}
                                        </a>
                                    </li>
                                )}
                                {lead.contacts.map((c) => (
                                    <li
                                        key={c.id}
                                        className="flex items-center gap-2"
                                    >
                                        <Mail className="size-4 shrink-0 text-muted-foreground" />
                                        <a
                                            href={`mailto:${c.email}`}
                                            className="truncate hover:underline"
                                        >
                                            {c.email}
                                        </a>
                                        {c.is_primary && (
                                            <span className="rounded bg-secondary px-1.5 text-[10px]">
                                                utama
                                            </span>
                                        )}
                                    </li>
                                ))}
                                {!lead.contacts.length && lead.email && (
                                    <li className="flex items-center gap-2">
                                        <Mail className="size-4 text-muted-foreground" />
                                        {lead.email}
                                    </li>
                                )}
                                {lead.website_url && (
                                    <li className="flex items-center gap-2">
                                        <Globe className="size-4 shrink-0 text-muted-foreground" />
                                        <a
                                            href={lead.website_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1 truncate hover:underline"
                                        >
                                            {lead.website_url.replace(
                                                /^https?:\/\//,
                                                '',
                                            )}
                                            <ExternalLink className="size-3" />
                                        </a>
                                    </li>
                                )}
                                {(lead.address || mapsUrl) && (
                                    <li className="flex items-start gap-2">
                                        <MapPin className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                        <span>
                                            {lead.address}
                                            {mapsUrl && (
                                                <a
                                                    href={mapsUrl}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="ml-1 text-xs underline"
                                                >
                                                    peta
                                                </a>
                                            )}
                                        </span>
                                    </li>
                                )}
                                {!lead.phone &&
                                    !lead.contacts.length &&
                                    !lead.email && (
                                        <li className="text-muted-foreground">
                                            Belum ada kontak. Jalankan audit
                                            untuk mencari email di website.
                                        </li>
                                    )}
                            </ul>
                            {wa && (
                                <p className="mt-3 text-xs text-muted-foreground">
                                    Tombol WhatsApp hanya membuka chat dengan
                                    teks siap kirim; Anda yang menekan kirim.
                                </p>
                            )}
                        </Card>

                        <Card title="Status">
                            <select
                                className={field}
                                value={lead.status}
                                onChange={(e) =>
                                    router.patch(
                                        `/leads/${lead.id}/status`,
                                        { status: e.target.value },
                                        { preserveScroll: true },
                                    )
                                }
                                aria-label="Status lead"
                            >
                                {statuses.map((s) => (
                                    <option key={s} value={s}>
                                        {statusLabel(s)}
                                    </option>
                                ))}
                            </select>
                        </Card>

                        <Card title="Aktivitas">
                            {lead.activities.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada aktivitas.
                                </p>
                            ) : (
                                <ol className="space-y-2.5 border-l pl-4">
                                    {lead.activities.map((a) => (
                                        <li key={a.id} className="text-sm">
                                            <span className="block">
                                                {a.title}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {fmtDate(a.occurred_at)}
                                            </span>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Card>
                    </div>
                </div>
            </Page>
        </>
    );
}

Show.layout = {
    breadcrumbs: [
        { title: 'Leads', href: '/leads' },
        { title: 'Detail', href: '#' },
    ],
};
