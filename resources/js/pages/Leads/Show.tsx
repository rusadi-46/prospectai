import { Select2 } from "@/components/select2";
import { Head, Link, router } from "@inertiajs/react";
import {
    ExternalLink,
    Globe,
    Mail,
    MapPin,
    FileText,
    MessageCircle,
    Pencil,
    Phone,
    RefreshCw,
    Sparkles,
    Trash2,
    Upload,
} from "lucide-react";
import { useState } from "react";
import { cn } from "@/lib/utils";
import { ConfirmDialog } from "@/components/prospectai/confirm-dialog";
import { LeadFormDialog } from "@/components/prospectai/lead-form";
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
} from "@/components/prospectai/ui";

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
        reach?: {
            whatsapp?: string;
            phone?: string;
            socials?: Record<string, string>;
        };
        inbound?: {
            name?: string;
            email?: string;
            whatsapp?: string | null;
            requested_at?: string;
        };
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
type Props = {
    lead: Lead;
    recommendations: Rec[];
    statuses: string[];
    outreach: { problems: string[]; proposal_url: string | null };
    proposalAi: {
        mode: "ai" | "template";
        label: string;
        reason: string | null;
    };
};

const SEV: Record<string, string> = {
    critical: "bg-rose-500/10 text-rose-700 dark:text-rose-300",
    high: "bg-orange-500/10 text-orange-700 dark:text-orange-300",
    medium: "bg-amber-500/10 text-amber-700 dark:text-amber-300",
    low: "bg-muted text-muted-foreground",
    info: "bg-muted text-muted-foreground",
};
const SEV_ORDER = ["critical", "high", "medium", "low", "info"];
const fmtDate = (d: string | null) =>
    d
        ? new Date(d).toLocaleString("id-ID", {
              dateStyle: "medium",
              timeStyle: "short",
          })
        : "—";

export default function Show({
    lead,
    recommendations,
    statuses,
    proposalAi,
    outreach,
}: Props) {
    const [busy, setBusy] = useState<string | null>(null);
    const [editOpen, setEditOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [locale, setLocale] = useState<"id" | "en">("id");
    const draft = lead.proposals.find((p) => p.status === "draft");
    const post = (
        url: string,
        key: string,
        data: Record<string, string> = {},
    ) =>
        router.post(url, data, {
            onStart: () => setBusy(key),
            onFinish: () => setBusy(null),
            preserveScroll: true,
        });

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
    const site = lead.website_url
        ?.replace(/^https?:\/\//, "")
        .replace(/\/$/, "");
    const issues = outreach.problems.map((p) => p.toLowerCase());
    // Short, specific, low-pressure: who we are not needed here, the observation is the hook.
    const pitch = outreach.proposal_url
        ? `Halo, kami sudah menyiapkan proposal singkat untuk ${lead.business_name}: ${outreach.proposal_url}\nSilakan dibaca. Bapak/Ibu bisa langsung memberi tanggapan dari halaman itu, atau balas pesan ini.`
        : `Halo, saya sempat mengecek ${site ? `website ${site}` : `profil online ${lead.business_name}`}. ${
              issues.length
                  ? `Ada beberapa hal yang bisa diperbaiki, misalnya ${issues.join(" dan ")}.`
                  : site
                    ? "Ada beberapa peluang perbaikan yang bisa membantu mendatangkan lebih banyak pelanggan."
                    : "Saya belum menemukan website resminya."
          } Boleh saya kirimkan ringkasan hasil pemeriksaannya? Gratis, tanpa kewajiban.`;
    const wa = whatsappUrl(
        lead.source_metadata?.reach?.whatsapp ?? lead.phone,
        pitch,
    );
    const socials = lead.source_metadata?.reach?.socials ?? {};
    const inbound = lead.source_metadata?.inbound;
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
                            {[lead.category?.replace(/_/g, " "), lead.city]
                                .filter(Boolean)
                                .join(" · ")}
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
                                    className={btn("primary")}
                                >
                                    <MessageCircle className="size-4" />{" "}
                                    WhatsApp
                                </a>
                            )}
                            <button
                                className={btn("ghost")}
                                onClick={() => setEditOpen(true)}
                            >
                                <Pencil className="size-4" /> Edit
                            </button>
                            <button
                                className={btn("danger")}
                                onClick={() => setDeleteOpen(true)}
                            >
                                <Trash2 className="size-4" /> Hapus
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
                                className={btn("ghost") + " mt-3"}
                                onClick={() =>
                                    post(`/leads/${lead.id}/rescore`, "rescore")
                                }
                                disabled={busy === "rescore"}
                            >
                                <RefreshCw className="size-4" /> Nilai ulang
                            </button>
                        </Card>

                        <Card
                            title="Audit website"
                            action={
                                lead.website_url && (
                                    <span className="flex gap-2">
                                        {audit && (
                                            <Link
                                                href={`/leads/${lead.id}/competitors`}
                                                className={btn("ghost")}
                                            >
                                                Bandingkan kompetitor
                                            </Link>
                                        )}
                                        <button
                                            className={btn("ghost")}
                                            disabled={busy === "crawl"}
                                            onClick={() =>
                                                post(
                                                    `/leads/${lead.id}/crawl`,
                                                    "crawl",
                                                )
                                            }
                                        >
                                            {audit
                                                ? "Audit ulang"
                                                : "Jalankan audit"}
                                        </button>
                                    </span>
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
                                            {" "}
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

                        <Card title="Proposal penawaran">
                            {draft ? (
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-muted/30 p-3 text-sm">
                                    <span>
                                        Ada draf{" "}
                                        <span className="font-medium">
                                            {draft.proposal_number}
                                        </span>
                                        . Selesaikan dulu sebelum membuat yang
                                        baru.
                                    </span>
                                    <Link
                                        href={`/proposals/${draft.id}`}
                                        className={btn("primary")}
                                    >
                                        <FileText className="size-4" /> Buka
                                        draf
                                    </Link>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                        Bahasa surat:
                                        {(["id", "en"] as const).map((lc) => (
                                            <button
                                                key={lc}
                                                type="button"
                                                onClick={() => setLocale(lc)}
                                                className={cn(
                                                    "rounded-md border px-2 py-0.5",
                                                    locale === lc
                                                        ? "border-primary bg-primary text-primary-foreground"
                                                        : "hover:bg-accent",
                                                )}
                                            >
                                                {lc === "id"
                                                    ? "Indonesia"
                                                    : "English"}
                                            </button>
                                        ))}
                                    </div>
                                    <div className="grid gap-2 sm:grid-cols-3">
                                        <button
                                            className="flex flex-col items-start gap-1 rounded-lg border p-3 text-left text-sm hover:bg-accent/50 disabled:opacity-50"
                                            disabled={
                                                busy === "proposal" ||
                                                proposalAi.mode !== "ai"
                                            }
                                            title={
                                                proposalAi.mode === "ai"
                                                    ? `Ditulis ${proposalAi.label}`
                                                    : `Tidak tersedia: ${proposalAi.reason}`
                                            }
                                            onClick={() =>
                                                post(
                                                    `/leads/${lead.id}/proposals/generate`,
                                                    "proposal",
                                                    { locale },
                                                )
                                            }
                                        >
                                            <span className="flex items-center gap-2 font-medium">
                                                <Sparkles className="size-4" />
                                                {busy === "proposal"
                                                    ? "AI sedang menulis…"
                                                    : "Buat dengan AI"}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {proposalAi.mode === "ai"
                                                    ? "Claude menulis surat dari hasil temuan. ±1 menit."
                                                    : `Tidak tersedia: ${proposalAi.reason}.`}
                                            </span>
                                        </button>
                                        <button
                                            className="flex flex-col items-start gap-1 rounded-lg border p-3 text-left text-sm hover:bg-accent/50 disabled:opacity-50"
                                            disabled={busy === "proposal"}
                                            onClick={() =>
                                                post(
                                                    `/leads/${lead.id}/proposals/generate`,
                                                    "proposal",
                                                    {
                                                        mode: "template",
                                                        locale,
                                                    },
                                                )
                                            }
                                        >
                                            <span className="flex items-center gap-2 font-medium">
                                                <Pencil className="size-4" />{" "}
                                                Tulis manual
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                Surat terisi dari temuan audit
                                                tanpa AI, lalu Anda edit bebas.
                                            </span>
                                        </button>
                                        <label className="flex cursor-pointer flex-col items-start gap-1 rounded-lg border p-3 text-left text-sm hover:bg-accent/50">
                                            <span className="flex items-center gap-2 font-medium">
                                                <Upload className="size-4" />
                                                {busy === "upload"
                                                    ? "Mengunggah…"
                                                    : "Unggah file"}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                PDF, Word, atau PowerPoint
                                                buatan sendiri.
                                            </span>
                                            <input
                                                type="file"
                                                className="sr-only"
                                                accept=".pdf,.doc,.docx,.ppt,.pptx,.odt"
                                                onChange={(e) => {
                                                    const file =
                                                        e.target.files?.[0];
                                                    if (!file) return;
                                                    router.post(
                                                        "/proposals/upload",
                                                        {
                                                            lead_id: String(
                                                                lead.id,
                                                            ),
                                                            title: `Proposal penawaran — ${lead.business_name}`,
                                                            file,
                                                        },
                                                        {
                                                            forceFormData: true,
                                                            onStart: () =>
                                                                setBusy(
                                                                    "upload",
                                                                ),
                                                            onFinish: () =>
                                                                setBusy(null),
                                                        },
                                                    );
                                                }}
                                            />
                                        </label>
                                    </div>
                                </div>
                            )}
                            {lead.proposals.length > 0 && (
                                <ul className="mt-4 divide-y border-t">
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
                                                    {statusLabel(p.status)} ·{" "}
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
                            {inbound && (
                                <p className="mb-3 rounded-lg bg-violet-500/10 px-3 py-2 text-xs">
                                    {`Lead masuk dari halaman audit gratis: ${inbound.name ?? ""} · ${inbound.email ?? ""}${inbound.whatsapp ? ` · WA +${inbound.whatsapp}` : ""}`}
                                </p>
                            )}
                            <ul className="space-y-2.5 text-sm">
                                {lead.source_metadata?.reach?.whatsapp && (
                                    <li className="flex items-center gap-2">
                                        <MessageCircle className="size-4 text-emerald-600" />
                                        <a
                                            href={`https://wa.me/${lead.source_metadata.reach.whatsapp}`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="hover:underline"
                                        >
                                            {`+${lead.source_metadata.reach.whatsapp}`}
                                        </a>
                                        <span className="rounded bg-emerald-500/15 px-1.5 text-[10px] text-emerald-700">
                                            WhatsApp di website
                                        </span>
                                    </li>
                                )}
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
                                {Object.keys(socials).length > 0 && (
                                    <li className="flex flex-wrap gap-1.5">
                                        {Object.entries(socials).map(
                                            ([net, url]) => (
                                                <a
                                                    key={net}
                                                    href={url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="rounded-md border px-2 py-0.5 text-xs capitalize hover:bg-accent"
                                                >
                                                    {net}
                                                </a>
                                            ),
                                        )}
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
                                                "",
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
                            <Select2
                                value={lead.status}
                                onChange={(v) => {
                                    if (v && v !== lead.status)
                                        router.patch(
                                            `/leads/${lead.id}/status`,
                                            { status: v },
                                            { preserveScroll: true },
                                        );
                                }}
                                aria-label="Status lead"
                                searchable={false}
                                options={statuses.map((s) => ({
                                    value: s,
                                    label: statusLabel(s),
                                }))}
                            />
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
                <LeadFormDialog
                    open={editOpen}
                    onOpenChange={setEditOpen}
                    lead={lead}
                />
                <ConfirmDialog
                    open={deleteOpen}
                    onOpenChange={setDeleteOpen}
                    title={`Hapus “${lead.business_name}”?`}
                    description="Lead disembunyikan dari semua daftar. Data tetap tersimpan di database dan bisa dipulihkan oleh admin."
                    onConfirm={() => router.delete(`/leads/${lead.id}`)}
                />
            </Page>
        </>
    );
}

Show.layout = {
    breadcrumbs: [
        { title: "Leads", href: "/leads" },
        { title: "Detail", href: "#" },
    ],
};
