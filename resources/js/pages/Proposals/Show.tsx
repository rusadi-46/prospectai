import { Head, Link, router, usePage } from "@inertiajs/react";
import {
    Download,
    FileText,
    Pencil,
    Printer,
    RotateCcw,
    Sparkles,
    Trash2,
    Upload,
    Copy,
    ExternalLink,
    Link2,
    MessageCircle,
} from "lucide-react";
import { useRef, useState } from "react";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";
import { ConfirmDialog } from "@/components/prospectai/confirm-dialog";
import {
    Card,
    Page,
    PageHeader,
    StatusPill,
    btn,
    field,
    rupiah,
    whatsappUrl,
} from "@/components/prospectai/ui";

type Item = {
    id: number;
    service_name: string;
    quantity: number;
    unit_price: string;
    subtotal: string;
};
type Proposal = {
    id: number;
    title: string;
    proposal_number: string;
    status: string;
    total_amount: string;
    currency: string;
    content: {
        executive_summary?: string;
        current_assessment?: unknown[];
        opportunities?: unknown[];
        recommended_services?: string[];
        investment_note?: string;
        assumptions?: string[];
        next_steps?: string[];
        generated_by?: "ai" | "template" | "uploaded_file" | string;
        ai_model?: string;
        sender?: string | null;
        opening?: string;
        background?: string;
        closing?: string;
        problems?: {
            title: string;
            explanation?: string;
            impact?: string;
            severity?: "high" | "medium" | "low";
        }[];
        solutions?: {
            title: string;
            explanation?: string;
            result?: string;
            points?: string[];
        }[];
        phases?: { period: string; phase: string; deliverables?: string }[];
    } | null;
    has_attachment: boolean;
    attachment_name: string | null;
    attachment_size: number | null;
    items: Item[];
    lead: {
        id: number;
        business_name: string;
        email: string | null;
        phone?: string | null;
        contacts: { id: number; email: string }[];
    };
};
type Sharing = {
    url: string | null;
    can_share: boolean;
    views: number;
    unique_visitors: number;
    first_viewed_at: string | null;
    last_viewed_at: string | null;
    response: "accept" | "call" | "question" | "decline" | null;
    responded_at: string | null;
    events: {
        type: string;
        name: string | null;
        message: string | null;
        created_at: string;
    }[];
};
const RESPONSE_LABEL: Record<string, { text: string; tone: string }> = {
    accept: {
        text: "Klien setuju",
        tone: "bg-emerald-500/15 text-emerald-700",
    },
    call: {
        text: "Minta dijadwalkan call",
        tone: "bg-brand/15 text-foreground",
    },
    question: {
        text: "Mengirim pertanyaan",
        tone: "bg-amber-500/15 text-amber-700",
    },
    decline: { text: "Belum tertarik", tone: "bg-rose-500/15 text-rose-700" },
};
const fmt = (iso: string | null) =>
    iso
        ? new Intl.DateTimeFormat("id-ID", {
              day: "numeric",
              month: "short",
              hour: "2-digit",
              minute: "2-digit",
          }).format(new Date(iso))
        : "—";

/** Online link for the client, with what they did with it. */
function ShareCard({
    sharing,
    proposalId,
    business,
    phone,
}: {
    sharing: Sharing;
    proposalId: number;
    business: string;
    phone?: string | null;
}) {
    const [copied, setCopied] = useState(false);
    const wa = sharing.url
        ? whatsappUrl(
              phone,
              `Halo, berikut proposal penawaran kami untuk ${business}: ${sharing.url}\nSilakan dibaca, dan Anda bisa langsung memberi tanggapan dari halaman tersebut.`,
          )
        : null;
    const response = sharing.response ? RESPONSE_LABEL[sharing.response] : null;

    return (
        <Card title="Link proposal online">
            {!sharing.url ? (
                sharing.can_share ? (
                    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <p className="text-muted-foreground">
                            Klien membuka proposal di browser, lalu bisa memilih
                            Setuju, Jadwalkan call, atau Bertanya. Anda melihat
                            kapan dibuka.
                        </p>
                        <button
                            className={btn("primary")}
                            onClick={() =>
                                router.post(
                                    `/proposals/${proposalId}/share`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <Link2 className="size-4" /> Buat link
                        </button>
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Setujui proposal dulu, lalu buat link untuk dikirim ke
                        klien.
                    </p>
                )
            ) : (
                <div className="space-y-4 text-sm">
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <input
                            className={field + " font-mono text-xs"}
                            readOnly
                            value={sharing.url}
                            onFocus={(e) => e.currentTarget.select()}
                        />
                        <div className="flex shrink-0 gap-2">
                            <button
                                className={btn("ghost")}
                                onClick={() =>
                                    navigator.clipboard
                                        ?.writeText(sharing.url!)
                                        .then(() => {
                                            setCopied(true);
                                            setTimeout(
                                                () => setCopied(false),
                                                2000,
                                            );
                                        })
                                }
                            >
                                <Copy className="size-4" />{" "}
                                {copied ? "Tersalin" : "Salin"}
                            </button>
                            {wa && (
                                <a
                                    className={btn("primary")}
                                    href={wa}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <MessageCircle className="size-4" />{" "}
                                    WhatsApp
                                </a>
                            )}
                            <a
                                className={btn("ghost")}
                                href={sharing.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                title="Pratinjau (tidak dihitung sebagai dibuka klien)"
                            >
                                <ExternalLink className="size-4" />
                            </a>
                        </div>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="rounded-lg border p-3">
                            <p className="text-xs text-muted-foreground">
                                Dibuka
                            </p>
                            <p className="text-lg font-semibold tabular-nums">{`${sharing.views}×`}</p>
                            <p className="text-xs text-muted-foreground">{`${sharing.unique_visitors} perangkat`}</p>
                        </div>
                        <div className="rounded-lg border p-3">
                            <p className="text-xs text-muted-foreground">
                                Pertama / terakhir dibuka
                            </p>
                            <p className="text-sm">
                                {fmt(sharing.first_viewed_at)}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {fmt(sharing.last_viewed_at)}
                            </p>
                        </div>
                        <div className="rounded-lg border p-3">
                            <p className="text-xs text-muted-foreground">
                                Tanggapan klien
                            </p>
                            {response ? (
                                <span
                                    className={cn(
                                        "mt-1 inline-block rounded-full px-2 py-0.5 text-xs font-medium",
                                        response.tone,
                                    )}
                                >
                                    {response.text}
                                </span>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada
                                </p>
                            )}
                        </div>
                    </div>
                    {sharing.events.length > 0 && (
                        <ul className="divide-y rounded-lg border">
                            {sharing.events.map((e, i) => (
                                <li key={i} className="px-3 py-2">
                                    <span className="text-xs text-muted-foreground">{`${RESPONSE_LABEL[e.type]?.text ?? e.type} · ${fmt(e.created_at)}${e.name ? ` · ${e.name}` : ""}`}</span>
                                    {e.message && (
                                        <p className="mt-0.5">{e.message}</p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {!wa && (
                        <p className="text-xs text-muted-foreground">
                            Nomor WhatsApp lead belum ada; salin link lalu kirim
                            manual.
                        </p>
                    )}
                </div>
            )}
        </Card>
    );
}

const text = (v: unknown): string =>
    typeof v === "string"
        ? v
        : v && typeof v === "object"
          ? String(
                (v as Record<string, unknown>).title ??
                    (v as Record<string, unknown>).service ??
                    (v as Record<string, unknown>).description ??
                    "",
            )
          : "";

type Content = NonNullable<Proposal["content"]>;

const LEVEL: Record<string, { text: string; tone: string }> = {
    high: { text: "TINGGI", tone: "bg-[#FEE2E2] text-[#DC2626]" },
    medium: { text: "SEDANG", tone: "bg-[#FEF9C3] text-[#B45309]" },
    low: { text: "RENDAH", tone: "bg-[#DCFCE7] text-[#15803D]" },
};

/** Preview of the offer letter in the same order the client reads it in the printed version. */
function Letter({ c, business }: { c: Content; business: string }) {
    const section = (title: string, body: ReactNode) => (
        <section className="space-y-2">
            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {title}
            </h3>
            {body}
        </section>
    );
    const cards = (
        rows: { title: string; explanation?: string; note?: string }[],
        noteLabel: string,
        tone: "warn" | "ok",
    ) => (
        <ol className="space-y-2">
            {rows.map((r, i) => (
                <li
                    key={i}
                    className="flex gap-3 rounded-lg border p-3 text-sm"
                >
                    <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-[11px] font-semibold text-primary-foreground">
                        {i + 1}
                    </span>
                    <div className="min-w-0 space-y-1">
                        <p className="font-medium">{r.title}</p>
                        {r.explanation && (
                            <p className="text-muted-foreground">
                                {r.explanation}
                            </p>
                        )}
                        {r.note && (
                            <p
                                className={cn(
                                    "rounded-md px-2 py-1 text-xs",
                                    tone === "warn"
                                        ? "bg-amber-500/10 text-amber-900 dark:text-amber-200"
                                        : "bg-emerald-500/10 text-emerald-900 dark:text-emerald-200",
                                )}
                            >
                                <span className="font-medium">
                                    {noteLabel}:
                                </span>{" "}
                                {r.note}
                            </p>
                        )}
                    </div>
                </li>
            ))}
        </ol>
    );

    return (
        <div className="max-w-3xl space-y-6 text-sm leading-relaxed">
            {(c.opening || c.background) &&
                section(
                    "1. Latar belakang",
                    <>
                        {c.opening && <p>{c.opening}</p>}
                        {c.background && <p>{c.background}</p>}
                    </>,
                )}
            {!!c.problems?.length &&
                section(
                    "2. Audit website saat ini",
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-[#1B3A5C] text-xs text-white">
                                <tr>
                                    <th className="px-3 py-2">No</th>
                                    <th className="px-3 py-2">
                                        Kategori masalah
                                    </th>
                                    <th className="px-3 py-2">Keterangan</th>
                                    <th className="px-3 py-2">Dampak</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {c.problems.map((p, i) => (
                                    <tr
                                        key={i}
                                        className="align-top even:bg-muted/40"
                                    >
                                        <td className="px-3 py-2 tabular-nums">
                                            {i + 1}
                                        </td>
                                        <td className="px-3 py-2 font-medium">
                                            {p.title}
                                        </td>
                                        <td className="px-3 py-2">
                                            {p.explanation}
                                            {p.impact && (
                                                <span className="mt-1 block text-xs text-muted-foreground">
                                                    {p.impact}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            <span
                                                className={cn(
                                                    "rounded px-2 py-0.5 text-[11px] font-bold",
                                                    LEVEL[
                                                        p.severity ?? "medium"
                                                    ].tone,
                                                )}
                                            >
                                                {
                                                    LEVEL[
                                                        p.severity ?? "medium"
                                                    ].text
                                                }
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>,
                )}
            {!!c.solutions?.length &&
                section(
                    "3. Solusi & pendekatan",
                    <div className="space-y-4">
                        {c.solutions.map((sol, i) => (
                            <div key={i}>
                                <p className="font-semibold text-[#1B3A5C] dark:text-foreground">{`3.${i + 1} ${sol.title}`}</p>
                                {sol.explanation && (
                                    <p className="text-muted-foreground">
                                        {sol.explanation}
                                    </p>
                                )}
                                {!!sol.points?.length && (
                                    <ul className="mt-1 list-disc pl-5">
                                        {sol.points.map((pt, j) => (
                                            <li key={j}>{pt}</li>
                                        ))}
                                    </ul>
                                )}
                                {sol.result && (
                                    <p className="mt-1 rounded-md bg-muted/60 px-2 py-1 text-xs">{`Hasil yang diharapkan: ${sol.result}`}</p>
                                )}
                            </div>
                        ))}
                    </div>,
                )}
            {!!c.phases?.length &&
                section(
                    "4. Timeline pengerjaan",
                    <ul className="divide-y rounded-lg border">
                        {c.phases.map((ph, i) => (
                            <li
                                key={i}
                                className="grid gap-1 px-3 py-2 sm:grid-cols-[9rem_12rem_1fr]"
                            >
                                <span className="font-medium">{ph.period}</span>
                                <span>{ph.phase}</span>
                                <span className="text-muted-foreground">
                                    {ph.deliverables}
                                </span>
                            </li>
                        ))}
                    </ul>,
                )}
            {!!c.next_steps?.length &&
                section(
                    "Langkah selanjutnya",
                    <ol className="list-decimal space-y-1 pl-5">
                        {c.next_steps.map((s, i) => (
                            <li key={i}>{s}</li>
                        ))}
                    </ol>,
                )}
            {c.closing && <p className="text-[0.95rem]">{c.closing}</p>}
            <p className="text-muted-foreground">
                Hormat kami,
                {c.sender && (
                    <span className="mt-6 block font-medium text-foreground">
                        {c.sender}
                    </span>
                )}
            </p>
            <p className="border-t pt-3 text-xs text-muted-foreground">
                Pratinjau isi. Estimasi biaya, “Mengapa memilih kami”, dan
                sampul ada di Cetak / PDF. Harga dan jadwal berasal dari katalog
                Anda, bukan dari AI.
            </p>
        </div>
    );
}

export default function Show({
    proposal,
    canDelete,
    uploadLimitMb,
    sharing,
}: {
    proposal: Proposal;
    canDelete: boolean;
    uploadLimitMb: number;
    sharing: Sharing;
}) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const fileRef = useRef<HTMLInputElement>(null);
    const fileError = (
        usePage().props.errors as Record<string, string> | undefined
    )?.file;
    const sendFile = (file: File | null) => {
        if (!file) return;
        router.post(
            `/proposals/${proposal.id}/attachment`,
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => {
                    if (fileRef.current) fileRef.current.value = "";
                },
            },
        );
    };
    const emails = [
        ...new Set([
            ...(proposal.lead.contacts ?? []).map((c) => c.email),
            ...(proposal.lead.email ? [proposal.lead.email] : []),
        ]),
    ];
    const [to, setTo] = useState(emails[0] ?? "");
    const c = proposal.content ?? {};
    // Letter layout for AI and template/manual letters; older list-style drafts keep the list view.
    const isLetter = !!(c.opening || c.problems?.length || c.solutions?.length);
    const list = (title: string, rows?: unknown[]) =>
        rows &&
        rows.length > 0 && (
            <div>
                <h3 className="mb-1.5 text-sm font-medium">{title}</h3>
                <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                    {rows.map((r, i) => (
                        <li key={i}>{text(r)}</li>
                    ))}
                </ul>
            </div>
        );

    return (
        <>
            <Head title={proposal.title} />
            <Page className="max-w-6xl">
                <PageHeader
                    title={proposal.lead.business_name}
                    description={
                        <span className="flex items-center gap-2">
                            {proposal.proposal_number}{" "}
                            <StatusPill status={proposal.status} />
                        </span>
                    }
                    actions={
                        <>
                            {proposal.status === "draft" && (
                                <Link
                                    href={`/proposals/${proposal.id}/edit`}
                                    className={btn("ghost")}
                                >
                                    <Pencil className="size-4" /> Edit
                                </Link>
                            )}
                            {proposal.status === "approved" && (
                                <button
                                    className={btn("ghost")}
                                    onClick={() =>
                                        router.post(
                                            `/proposals/${proposal.id}/reopen`,
                                        )
                                    }
                                    title="Kembalikan ke draf agar bisa diedit"
                                >
                                    <RotateCcw className="size-4" /> Kembalikan
                                    ke draf
                                </button>
                            )}
                            <a
                                className={btn("ghost")}
                                href={`/sales/proposals/${proposal.id}/print`}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <Printer className="size-4" /> Cetak / PDF
                            </a>
                            {proposal.status === "draft" && (
                                <button
                                    className={btn("primary")}
                                    onClick={() =>
                                        router.post(
                                            `/proposals/${proposal.id}/approve`,
                                        )
                                    }
                                >
                                    Setujui proposal
                                </button>
                            )}
                            {canDelete && (
                                <button
                                    className={btn("danger")}
                                    onClick={() => setConfirmDelete(true)}
                                >
                                    <Trash2 className="size-4" /> Hapus
                                </button>
                            )}
                        </>
                    }
                />

                <ShareCard
                    sharing={sharing}
                    proposalId={proposal.id}
                    business={proposal.lead.business_name}
                    phone={proposal.lead.phone}
                />

                <Card
                    title="Isi proposal"
                    action={
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                            {c.generated_by === "ai" ? (
                                <>
                                    <Sparkles className="size-3.5" /> Ditulis AI
                                    {c.ai_model
                                        ? ` · ${c.ai_model.replace("claude:", "Claude ")}`
                                        : ""}
                                </>
                            ) : c.generated_by === "uploaded_file" ? (
                                "File unggahan"
                            ) : (
                                "Manual dari temuan audit"
                            )}
                        </span>
                    }
                >
                    {isLetter ? (
                        <Letter c={c} business={proposal.lead.business_name} />
                    ) : (
                        <div className="space-y-5">
                            {c.executive_summary && (
                                <p className="text-sm">{c.executive_summary}</p>
                            )}
                            {list("Temuan", c.current_assessment)}
                            {list("Peluang", c.opportunities)}
                            {list(
                                "Layanan yang direkomendasikan",
                                c.recommended_services,
                            )}
                            {list("Langkah berikutnya", c.next_steps)}
                            {list("Asumsi & batasan", c.assumptions)}
                            {c.investment_note && (
                                <p className="text-xs text-muted-foreground">
                                    {c.investment_note}
                                </p>
                            )}
                        </div>
                    )}
                </Card>

                <Card title="File proposal">
                    {proposal.has_attachment ? (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex min-w-0 items-center gap-3">
                                <FileText className="size-5 shrink-0 text-muted-foreground" />
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium">
                                        {proposal.attachment_name}
                                    </p>
                                    {proposal.attachment_size != null && (
                                        <p className="text-xs text-muted-foreground">
                                            {(
                                                proposal.attachment_size /
                                                1024 /
                                                1024
                                            ).toFixed(2)}{" "}
                                            MB
                                        </p>
                                    )}
                                </div>
                            </div>
                            <div className="flex gap-2">
                                <a
                                    className={btn("ghost")}
                                    href={`/proposals/${proposal.id}/download`}
                                >
                                    <Download className="size-4" /> Unduh
                                </a>
                                {proposal.status === "draft" && (
                                    <button
                                        className={btn("danger")}
                                        onClick={() =>
                                            router.delete(
                                                `/proposals/${proposal.id}/attachment`,
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Hapus file
                                    </button>
                                )}
                            </div>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Belum ada file. Unggah proposal buatan sendiri (PDF,
                            Word, atau PowerPoint) untuk disimpan bersama draf
                            ini.
                        </p>
                    )}
                    {proposal.status === "draft" && (
                        <div className="mt-4">
                            <input
                                ref={fileRef}
                                type="file"
                                className="hidden"
                                accept=".pdf,.doc,.docx,.ppt,.pptx,.odt"
                                onChange={(e) =>
                                    sendFile(e.target.files?.[0] ?? null)
                                }
                            />
                            <button
                                className={btn("ghost")}
                                onClick={() => fileRef.current?.click()}
                            >
                                <Upload className="size-4" />{" "}
                                {proposal.has_attachment
                                    ? "Ganti file"
                                    : "Unggah file"}
                            </button>
                            <span className="ml-3 text-xs text-muted-foreground">
                                {`PDF, DOC(X), PPT(X), ODT · maks. ${uploadLimitMb} MB`}
                            </span>
                            {fileError && (
                                <p className="mt-2 text-xs text-destructive">
                                    {fileError}
                                </p>
                            )}
                        </div>
                    )}
                </Card>

                <Card title="Rincian harga">
                    {proposal.items.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada item harga. Atur layanan dan harga di{" "}
                            <a className="underline" href="/sales/services">
                                katalog layanan
                            </a>
                            , lalu susun penawaran di{" "}
                            <Link
                                className="underline"
                                href={`/proposals/${proposal.id}/edit`}
                            >
                                edit proposal ini
                            </Link>
                            .
                        </p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {proposal.items.map((i) => (
                                <li
                                    key={i.id}
                                    className="flex justify-between gap-3 py-2"
                                >
                                    <span>
                                        {i.service_name} × {i.quantity}
                                    </span>
                                    <span className="tabular-nums">
                                        {rupiah(i.subtotal)}
                                    </span>
                                </li>
                            ))}
                            <li className="flex justify-between py-2 font-medium">
                                <span>Total</span>
                                <span className="tabular-nums">
                                    {rupiah(proposal.total_amount)}
                                </span>
                            </li>
                        </ul>
                    )}
                </Card>

                {proposal.status === "approved" && (
                    <Card title="Kirim lewat email">
                        <p className="mb-3 text-sm text-muted-foreground">
                            Membuat draft email. Draft harus Anda setujui lagi
                            di Outreach sebelum benar-benar dikirim.
                        </p>
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <input
                                className={field}
                                type="email"
                                placeholder="email penerima"
                                value={to}
                                onChange={(e) => setTo(e.target.value)}
                                list="lead-emails"
                            />
                            <datalist id="lead-emails">
                                {emails.map((e) => (
                                    <option key={e} value={e} />
                                ))}
                            </datalist>
                            <button
                                className={btn("primary") + " shrink-0"}
                                disabled={!to}
                                onClick={() =>
                                    router.post(
                                        `/leads/${proposal.lead.id}/proposals/${proposal.id}/email-draft`,
                                        { recipient_email: to },
                                    )
                                }
                            >
                                Buat draft
                            </button>
                        </div>
                    </Card>
                )}
                <ConfirmDialog
                    open={confirmDelete}
                    onOpenChange={setConfirmDelete}
                    title="Hapus proposal ini?"
                    description="Draf email yang menunggu untuk proposal ini ikut dihapus. Proposal yang sudah terkirim atau diterima tidak bisa dihapus."
                    onConfirm={() => router.delete(`/proposals/${proposal.id}`)}
                />
            </Page>
        </>
    );
}

Show.layout = {
    breadcrumbs: [
        { title: "Proposals", href: "/proposals" },
        { title: "Detail", href: "#" },
    ],
};
