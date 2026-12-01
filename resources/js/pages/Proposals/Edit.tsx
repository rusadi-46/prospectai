import { Head, Link, router, useForm } from "@inertiajs/react";
import { Plus, ShieldCheck, Sparkles, Trash2 } from "lucide-react";
import { useState } from "react";
import type { FormEvent } from "react";
import { cn } from "@/lib/utils";
import {
    Card,
    Page,
    PageHeader,
    btn,
    field,
    rupiah,
} from "@/components/prospectai/ui";
import { confirmAction } from "@/lib/dialogs";

type Item = {
    service_name: string;
    description: string | null;
    quantity: number;
    unit_price: string | number;
};
/** One problem or solution card of an AI offer letter; `note` is the impact (problem) or expected result (solution). */
type Row = {
    title: string;
    explanation?: string;
    impact?: string;
    result?: string;
    service_key?: string;
    severity?: "high" | "medium" | "low";
    points?: string[] | string;
};
type Phase = { period: string; phase: string; deliverables: string };
const LEVELS = [
    ["high", "Tinggi"],
    ["medium", "Sedang"],
    ["low", "Rendah"],
] as const;
type Proposal = {
    id: number;
    title: string;
    proposal_number: string;
    valid_until: string | null;
    scope_of_work: string | null;
    timeline: string | null;
    notes: string | null;
    subtotal: string | null;
    discount_amount: string | null;
    tax_rate: string | null;
    content: {
        executive_summary?: string;
        current_assessment?: unknown[];
        opportunities?: unknown[];
        investment_note?: string;
        next_steps?: unknown[];
        assumptions?: unknown[];
        locale?: string;
        generated_by?: "ai" | "template" | "uploaded_file" | string;
        opening?: string;
        background?: string;
        closing?: string;
        problems?: Row[];
        solutions?: Row[];
        ai_review?: AiReview;
        phases?: Phase[];
    } | null;
    items: Item[];
    lead: { id: number; business_name: string };
};

const ta = field.replace("h-9", "py-2 leading-relaxed");
const asLines = (v?: unknown[]): string =>
    (v ?? [])
        .map((x) =>
            typeof x === "string"
                ? x
                : x && typeof x === "object"
                  ? String(
                        (x as Record<string, unknown>).title ??
                            (x as Record<string, unknown>).description ??
                            "",
                    )
                  : "",
        )
        .filter(Boolean)
        .join("\n");
const toList = (s: string) =>
    s
        .split("\n")
        .map((l) => l.trim())
        .filter(Boolean);

function RowsEditor({
    title,
    noteLabel,
    noteKey,
    rows,
    onChange,
}: {
    title: string;
    noteLabel: string;
    noteKey: "impact" | "result";
    rows: Row[];
    onChange: (rows: Row[]) => void;
}) {
    const set = (i: number, patch: Partial<Row>) =>
        onChange(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));

    return (
        <fieldset className="space-y-2">
            <legend className="mb-1 text-xs font-medium text-muted-foreground">
                {title}
            </legend>
            {rows.map((r, i) => (
                <div key={i} className="space-y-2 rounded-lg border p-3">
                    <div className="flex flex-wrap gap-2 sm:flex-nowrap">
                        <span className="flex size-6 shrink-0 items-center justify-center self-center rounded-full bg-primary text-xs font-semibold text-primary-foreground">
                            {i + 1}
                        </span>
                        <input
                            className={cn(field, "min-w-0 flex-1")}
                            placeholder="Judul singkat"
                            value={r.title}
                            onChange={(e) => set(i, { title: e.target.value })}
                        />
                        {noteKey === "impact" && (
                            <select
                                aria-label="Dampak"
                                className={cn(
                                    field,
                                    // Di ponsel pindah ke baris sendiri agar judul tidak terjepit.
                                    "order-last sm:order-none sm:w-40 sm:shrink-0",
                                )}
                                value={r.severity ?? "medium"}
                                onChange={(e) =>
                                    set(i, {
                                        severity: e.target
                                            .value as Row["severity"],
                                    })
                                }
                            >
                                {LEVELS.map(([v, l]) => (
                                    <option
                                        key={v}
                                        value={v}
                                    >{`Dampak: ${l}`}</option>
                                ))}
                            </select>
                        )}
                        <button
                            type="button"
                            aria-label="Hapus"
                            title="Hapus"
                            className="rounded-md p-2 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                            onClick={() =>
                                onChange(rows.filter((_, j) => j !== i))
                            }
                        >
                            <Trash2 className="size-4" />
                        </button>
                    </div>
                    <textarea
                        className={ta + " h-20"}
                        placeholder="Penjelasan dengan bahasa sehari-hari"
                        value={r.explanation ?? ""}
                        onChange={(e) =>
                            set(i, { explanation: e.target.value })
                        }
                    />
                    {noteKey === "result" && (
                        <textarea
                            className={ta + " h-24"}
                            placeholder="Poin pekerjaan, satu per baris"
                            value={
                                Array.isArray(r.points)
                                    ? r.points.join("\n")
                                    : (r.points ?? "")
                            }
                            onChange={(e) => set(i, { points: e.target.value })}
                        />
                    )}
                    <input
                        className={field}
                        placeholder={noteLabel}
                        value={r[noteKey] ?? ""}
                        onChange={(e) => set(i, { [noteKey]: e.target.value })}
                    />
                </div>
            ))}
            <button
                type="button"
                className={btn("ghost")}
                onClick={() =>
                    onChange([
                        ...rows,
                        { title: "", explanation: "", [noteKey]: "" },
                    ])
                }
            >
                <Plus className="size-4" /> Tambah
            </button>
        </fieldset>
    );
}

type AiReady = {
    mode: "ai" | "template";
    label: string;
    reason: string | null;
};
type AiReview = {
    verdict: "ready" | "needs_changes";
    issues: { section: string; problem: string; suggestion: string }[];
    at: string;
};

/** Rewrite the letter with AI (optional instruction) or let AI check it before sending. Both save on the server. */
function AiPanel({
    proposalId,
    ai,
    review,
    dirty,
}: {
    proposalId: number;
    ai: AiReady;
    review?: AiReview;
    dirty: boolean;
}) {
    const [instruction, setInstruction] = useState("");
    const [busy, setBusy] = useState<"rewrite" | "review" | null>(null);
    const ready = ai.mode === "ai";
    const run = async (kind: "rewrite" | "review") => {
        // AI works on the saved draft, so unsaved edits would be overwritten (rewrite) or ignored (review).
        if (dirty) {
            const ok = await confirmAction({
                title: "Ada perubahan yang belum disimpan",
                message:
                    "AI bekerja dari versi yang tersimpan. Simpan dulu agar perubahan Anda ikut dipakai, atau lanjutkan dan buang perubahan itu.",
                confirmLabel: "Lanjutkan tanpa menyimpan",
            });
            if (!ok) return;
        }
        router.post(
            `/proposals/${proposalId}/ai-${kind}`,
            kind === "rewrite" ? { instruction } : {},
            {
                preserveScroll: kind === "review",
                onStart: () => setBusy(kind),
                onFinish: () => setBusy(null),
            },
        );
    };

    return (
        <Card title="Bantuan AI">
            {!ready ? (
                <p className="text-sm text-muted-foreground">
                    {`AI tidak tersedia: ${ai.reason}. Anda tetap bisa mengedit manual.`}
                </p>
            ) : (
                <div className="space-y-4">
                    <div className="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                        <div>
                            <label className="mb-1 block text-xs font-medium text-muted-foreground">
                                Instruksi tambahan (opsional)
                            </label>
                            <input
                                className={field}
                                maxLength={500}
                                placeholder="mis. nada lebih santai, fokus ke SEO lokal, lebih singkat"
                                value={instruction}
                                onChange={(e) => setInstruction(e.target.value)}
                            />
                        </div>
                        <div className="flex gap-2">
                            <button
                                type="button"
                                className={btn("primary")}
                                disabled={busy !== null}
                                onClick={() => run("rewrite")}
                            >
                                <Sparkles className="size-4" />
                                {busy === "rewrite"
                                    ? "AI menulis…"
                                    : "Tulis ulang dengan AI"}
                            </button>
                            <button
                                type="button"
                                className={btn("ghost")}
                                disabled={busy !== null}
                                onClick={() => run("review")}
                            >
                                <ShieldCheck className="size-4" />
                                {busy === "review"
                                    ? "Memeriksa…"
                                    : "Periksa dengan AI"}
                            </button>
                        </div>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {`${ai.label}. Tulis ulang mengganti pembuka sampai penutup; item harga, lingkup, dan jadwal tidak diubah. Periksa hanya memberi catatan sebelum dikirim. ±1–4 ribu token per aksi.`}
                    </p>
                </div>
            )}
            {review && (
                <div
                    className={cn(
                        "mt-4 rounded-lg border p-3 text-sm",
                        review.issues.length
                            ? "border-amber-500/30 bg-amber-500/5"
                            : "border-emerald-500/30 bg-emerald-500/5",
                    )}
                >
                    <p className="font-medium">
                        {review.issues.length
                            ? `Hasil pemeriksaan AI: ${review.issues.length} catatan`
                            : "Hasil pemeriksaan AI: siap dikirim"}
                    </p>
                    {review.issues.length > 0 && (
                        <ol className="mt-2 list-decimal space-y-2 pl-5">
                            {review.issues.map((i, n) => (
                                <li key={n}>
                                    {i.section && (
                                        <span className="text-xs font-medium uppercase text-muted-foreground">
                                            {i.section} ·{" "}
                                        </span>
                                    )}
                                    {i.problem}
                                    {i.suggestion && (
                                        <span className="block text-xs text-muted-foreground">
                                            {`Saran: ${i.suggestion}`}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ol>
                    )}
                </div>
            )}
        </Card>
    );
}

export default function Edit({
    proposal,
    ai,
}: {
    proposal: Proposal;
    ai: AiReady;
}) {
    const c = proposal.content ?? {};
    const isLetter = !!(c.opening || c.problems?.length || c.solutions?.length);
    const form = useForm({
        title: proposal.title,
        valid_until: proposal.valid_until?.slice(0, 10) ?? "",
        executive_summary: c.executive_summary ?? "",
        assessment: asLines(c.current_assessment),
        opportunities_text: asLines(c.opportunities),
        investment_note: c.investment_note ?? "",
        next_steps: asLines(c.next_steps),
        assumptions: asLines(c.assumptions),
        locale: c.locale ?? "id",
        opening: c.opening ?? "",
        background: c.background ?? c.executive_summary ?? "",
        closing: c.closing ?? "",
        problems: (c.problems ?? []).map((p) => ({
            title: p.title ?? "",
            explanation: p.explanation ?? "",
            impact: p.impact ?? "",
            severity: p.severity ?? "medium",
        })),
        solutions: (c.solutions ?? []).map((s) => ({
            title: s.title ?? "",
            explanation: s.explanation ?? "",
            result: s.result ?? "",
            service_key: s.service_key ?? "",
            points: Array.isArray(s.points)
                ? s.points.join("\n")
                : (s.points ?? ""),
        })),
        phases: (c.phases ?? []).map((ph) => ({
            period: ph.period ?? "",
            phase: ph.phase ?? "",
            deliverables: ph.deliverables ?? "",
        })),
        scope_of_work: proposal.scope_of_work ?? "",
        timeline: proposal.timeline ?? "",
        notes: proposal.notes ?? "",
        discount_amount: Number(proposal.discount_amount ?? 0),
        tax_rate: Number(proposal.tax_rate ?? 0),
        items: proposal.items.map((i) => ({
            service_name: i.service_name,
            description: i.description ?? "",
            quantity: i.quantity,
            unit_price: Number(i.unit_price),
        })),
    });

    const subtotal = form.data.items.reduce(
        (a, i) => a + (Number(i.quantity) || 0) * (Number(i.unit_price) || 0),
        0,
    );
    const discount = Math.min(
        Math.max(0, Number(form.data.discount_amount) || 0),
        subtotal,
    );
    const tax = Math.round(
        ((subtotal - discount) * (Number(form.data.tax_rate) || 0)) / 100,
    );
    const total = subtotal - discount + tax;

    const setItem = (
        i: number,
        patch: Partial<(typeof form.data.items)[number]>,
    ) =>
        form.setData(
            "items",
            form.data.items.map((it, j) =>
                j === i ? { ...it, ...patch } : it,
            ),
        );

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            title: d.title,
            valid_until: d.valid_until || null,
            executive_summary: d.executive_summary,
            current_assessment: toList(d.assessment),
            opportunities: toList(d.opportunities_text),
            investment_note: d.investment_note,
            next_steps: toList(d.next_steps),
            assumptions: toList(d.assumptions),
            locale: d.locale,
            ...(isLetter
                ? {
                      opening: d.opening,
                      background: d.background,
                      closing: d.closing,
                      problems: d.problems.filter((p) => p.title.trim()),
                      solutions: d.solutions
                          .filter((s) => s.title.trim())
                          .map((s) => ({
                              ...s,
                              points: String(s.points ?? "")
                                  .split("\n")
                                  .map((x) => x.trim())
                                  .filter(Boolean),
                          })),
                      phases: d.phases.filter(
                          (ph) => ph.period.trim() && ph.phase.trim(),
                      ),
                  }
                : {}),
            scope_of_work: d.scope_of_work || null,
            timeline: d.timeline || null,
            notes: d.notes || null,
            discount_amount: d.discount_amount || 0,
            tax_rate: d.tax_rate || 0,
            items: d.items,
        }));
        form.put(`/proposals/${proposal.id}`);
    };

    const label = (t: string) => (
        <label className="mb-1 block text-xs font-medium text-muted-foreground">
            {t}
        </label>
    );
    const err = (k: string) =>
        (form.errors as Record<string, string>)[k] && (
            <p className="mt-1 text-xs text-destructive">
                {(form.errors as Record<string, string>)[k]}
            </p>
        );

    return (
        <>
            <Head title={`Edit ${proposal.title}`} />
            <Page className="max-w-5xl">
                <PageHeader
                    eyebrow="Proposal"
                    title="Edit proposal"
                    description={`${proposal.lead.business_name} · ${proposal.proposal_number}`}
                    actions={
                        <Link
                            href={`/proposals/${proposal.id}`}
                            className={btn("ghost")}
                        >
                            Batal
                        </Link>
                    }
                />
                <form onSubmit={submit} className="space-y-6">
                    <AiPanel
                        proposalId={proposal.id}
                        ai={ai}
                        review={c.ai_review}
                        dirty={form.isDirty}
                    />
                    <Card title="Bahasa dan template">
                        <div className="flex flex-wrap items-end gap-3">
                            <div>
                                {label(
                                    "Bahasa dokumen (judul bagian saat dicetak)",
                                )}
                                <select
                                    className={field}
                                    value={form.data.locale}
                                    onChange={(e) =>
                                        form.setData("locale", e.target.value)
                                    }
                                >
                                    <option value="id">Bahasa Indonesia</option>
                                    <option value="en">English</option>
                                </select>
                            </div>
                            {(["id", "en"] as const).map((lc) => (
                                <button
                                    key={lc}
                                    type="button"
                                    className={btn("ghost")}
                                    onClick={async () => {
                                        const ok = await confirmAction({
                                            title: `Terapkan template ${lc === "id" ? "Indonesia" : "English"}?`,
                                            message:
                                                "Isi draf ini (teks dan item harga) akan diganti dengan template baru dari hasil audit. Perubahan yang belum disimpan akan hilang.",
                                            confirmLabel: "Terapkan template",
                                        });
                                        if (ok)
                                            router.post(
                                                `/proposals/${proposal.id}/template`,
                                                { locale: lc },
                                            );
                                    }}
                                >
                                    Terapkan template{" "}
                                    {lc === "id" ? "Indonesia" : "English"}
                                </button>
                            ))}
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Template disusun dari hasil audit, tanpa AI, lalu
                            bisa Anda edit bebas. Menerapkan template mengganti
                            seluruh isi draf ini.
                        </p>
                    </Card>

                    <Card title="Informasi utama">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                                {label("Judul proposal *")}
                                <input
                                    className={field}
                                    required
                                    value={form.data.title}
                                    onChange={(e) =>
                                        form.setData("title", e.target.value)
                                    }
                                />
                                {err("title")}
                            </div>
                            <div>
                                {label("Berlaku sampai")}
                                <input
                                    className={field}
                                    type="date"
                                    value={form.data.valid_until}
                                    onChange={(e) =>
                                        form.setData(
                                            "valid_until",
                                            e.target.value,
                                        )
                                    }
                                />
                                {err("valid_until")}
                            </div>
                            {!isLetter && (
                                <div className="sm:col-span-3">
                                    {label("Ringkasan eksekutif")}
                                    <textarea
                                        className={ta + " h-28"}
                                        value={form.data.executive_summary}
                                        onChange={(e) =>
                                            form.setData(
                                                "executive_summary",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            )}
                        </div>
                    </Card>

                    {isLetter && (
                        <Card title="Isi surat penawaran">
                            <div className="space-y-5">
                                <div>
                                    {label("Pembuka")}
                                    <textarea
                                        className={ta + " h-20"}
                                        value={form.data.opening}
                                        onChange={(e) =>
                                            form.setData(
                                                "opening",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div>
                                    {label(
                                        "Landasan (apa yang kami tinjau dan kondisinya)",
                                    )}
                                    <textarea
                                        className={ta + " h-28"}
                                        value={form.data.background}
                                        onChange={(e) =>
                                            form.setData(
                                                "background",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <RowsEditor
                                    title="Masalah yang kami temukan"
                                    noteLabel="Dampaknya bagi bisnis"
                                    noteKey="impact"
                                    rows={form.data.problems}
                                    onChange={(rows) =>
                                        form.setData(
                                            "problems",
                                            rows as typeof form.data.problems,
                                        )
                                    }
                                />
                                <RowsEditor
                                    title="Solusi yang kami tawarkan"
                                    noteLabel="Hasil yang diharapkan"
                                    noteKey="result"
                                    rows={form.data.solutions}
                                    onChange={(rows) =>
                                        form.setData(
                                            "solutions",
                                            rows as typeof form.data.solutions,
                                        )
                                    }
                                />
                                <div>
                                    {label("Penutup")}
                                    <textarea
                                        className={ta + " h-20"}
                                        value={form.data.closing}
                                        onChange={(e) =>
                                            form.setData(
                                                "closing",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </Card>
                    )}

                    {isLetter && (
                        <Card title="Timeline pengerjaan (tabel)">
                            <div className="space-y-2">
                                {form.data.phases.map((ph, i) => (
                                    <div
                                        key={i}
                                        className="grid gap-2 rounded-lg border p-3 md:grid-cols-[9rem_12rem_1fr_auto]"
                                    >
                                        <input
                                            className={field}
                                            placeholder="Periode, mis. Minggu 1"
                                            value={ph.period}

                                            onChange={(e) =>
                                                form.setData(
                                                    "phases",
                                                    form.data.phases.map(
                                                        (x, j) =>
                                                            j === i
                                                                ? {
                                                                      ...x,
                                                                      period: e
                                                                          .target
                                                                          .value,
                                                                  }
                                                                : x,
                                                    ),
                                                )
                                            }
                                        />

                                        <input
                                            className={field}
                                            placeholder="Fase"
                                            value={ph.phase}

                                            onChange={(e) =>
                                                form.setData(
                                                    "phases",
                                                    form.data.phases.map(
                                                        (x, j) =>
                                                            j === i
                                                                ? {
                                                                      ...x,
                                                                      phase: e
                                                                          .target
                                                                          .value,
                                                                  }
                                                                : x,
                                                    ),
                                                )
                                            }
                                        />

                                        <input
                                            className={field}
                                            placeholder="Deliverable"
                                            value={ph.deliverables}

                                            onChange={(e) =>
                                                form.setData(
                                                    "phases",
                                                    form.data.phases.map(
                                                        (x, j) =>
                                                            j === i
                                                                ? {
                                                                      ...x,
                                                                      deliverables:
                                                                          e
                                                                              .target
                                                                              .value,
                                                                  }
                                                                : x,
                                                    ),
                                                )
                                            }
                                        />

                                        <button
                                            type="button"
                                            aria-label="Hapus fase"
                                            title="Hapus fase"

                                            className="rounded-md p-2 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"

                                            onClick={() =>
                                                form.setData(
                                                    "phases",
                                                    form.data.phases.filter(
                                                        (_, j) => j !== i,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </button>
                                    </div>
                                ))}

                                <button
                                    type="button"
                                    className={btn("ghost")}

                                    onClick={() =>
                                        form.setData("phases", [
                                            ...form.data.phases,
                                            {
                                                period: "",
                                                phase: "",
                                                deliverables: "",
                                            },
                                        ])
                                    }
                                >
                                    <Plus className="size-4" /> Tambah fase
                                </button>
                            </div>
                        </Card>
                    )}

                    {!isLetter && (
                        <Card title="Temuan dan peluang">
                            <div className="grid gap-4 md:grid-cols-2">
                                <div>
                                    {label("Temuan (satu per baris)")}
                                    <textarea
                                        className={ta + " h-40"}
                                        value={form.data.assessment}
                                        onChange={(e) =>
                                            form.setData(
                                                "assessment",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div>
                                    {label("Peluang (satu per baris)")}
                                    <textarea
                                        className={ta + " h-40"}
                                        value={form.data.opportunities_text}
                                        onChange={(e) =>
                                            form.setData(
                                                "opportunities_text",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </Card>
                    )}

                    <Card title="Langkah berikutnya dan asumsi">
                        <div className="grid gap-4 md:grid-cols-2">
                            <div>
                                {label("Langkah berikutnya (satu per baris)")}
                                <textarea
                                    className={ta + " h-32"}
                                    value={form.data.next_steps}
                                    onChange={(e) =>
                                        form.setData(
                                            "next_steps",
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div>
                                {label("Asumsi & batasan (satu per baris)")}
                                <textarea
                                    className={ta + " h-32"}
                                    value={form.data.assumptions}
                                    onChange={(e) =>
                                        form.setData(
                                            "assumptions",
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        </div>
                    </Card>

                    <Card title="Rincian harga">
                        <div className="space-y-3">
                            {form.data.items.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada item. Tambahkan layanan dan
                                    harganya.
                                </p>
                            )}
                            {form.data.items.map((it, i) => (
                                <div
                                    key={i}
                                    className="grid gap-2 rounded-lg border p-3 md:grid-cols-12"
                                >
                                    <div className="md:col-span-5">
                                        {label("Layanan *")}
                                        <input
                                            className={field}
                                            required
                                            value={it.service_name}
                                            onChange={(e) =>
                                                setItem(i, {
                                                    service_name:
                                                        e.target.value,
                                                })
                                            }
                                        />
                                        {err(`items.${i}.service_name`)}
                                    </div>
                                    <div className="md:col-span-2">
                                        {label("Jumlah")}
                                        <input
                                            className={field}
                                            type="number"
                                            min={1}
                                            required
                                            value={it.quantity}
                                            onChange={(e) =>
                                                setItem(i, {
                                                    quantity: Number(
                                                        e.target.value,
                                                    ),
                                                })
                                            }
                                        />
                                    </div>
                                    <div className="md:col-span-3">
                                        {label("Harga satuan (IDR)")}
                                        <input
                                            className={field}
                                            type="number"
                                            min={0}
                                            required
                                            value={it.unit_price}
                                            onChange={(e) =>
                                                setItem(i, {
                                                    unit_price: Number(
                                                        e.target.value,
                                                    ),
                                                })
                                            }
                                        />
                                    </div>
                                    <div className="flex items-end justify-between gap-2 md:col-span-2">
                                        <span className="pb-2 text-sm tabular-nums text-muted-foreground">
                                            {rupiah(
                                                (Number(it.quantity) || 0) *
                                                    (Number(it.unit_price) ||
                                                        0),
                                            )}
                                        </span>
                                        <button
                                            type="button"
                                            aria-label="Hapus item"
                                            title="Hapus item"
                                            className="mb-0.5 rounded-md p-2 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                            onClick={() =>
                                                form.setData(
                                                    "items",
                                                    form.data.items.filter(
                                                        (_, j) => j !== i,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </button>
                                    </div>
                                    <div className="md:col-span-12">
                                        <input
                                            className={field}
                                            placeholder="Deskripsi (opsional)"
                                            value={it.description ?? ""}
                                            onChange={(e) =>
                                                setItem(i, {
                                                    description: e.target.value,
                                                })
                                            }
                                        />
                                    </div>
                                </div>
                            ))}
                            <button
                                type="button"
                                className={btn("ghost")}
                                onClick={() =>
                                    form.setData("items", [
                                        ...form.data.items,
                                        {
                                            service_name: "",
                                            description: "",
                                            quantity: 1,
                                            unit_price: 0,
                                        },
                                    ])
                                }
                            >
                                <Plus className="size-4" /> Tambah item
                            </button>
                        </div>
                        <div className="mt-5 grid gap-4 border-t pt-4 sm:grid-cols-2">
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    {label("Diskon (IDR)")}
                                    <input
                                        className={field}
                                        type="number"
                                        min={0}
                                        value={form.data.discount_amount}
                                        onChange={(e) =>
                                            form.setData(
                                                "discount_amount",
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                                <div>
                                    {label("Pajak (%)")}
                                    <input
                                        className={field}
                                        type="number"
                                        min={0}
                                        max={100}
                                        step="0.1"
                                        value={form.data.tax_rate}
                                        onChange={(e) =>
                                            form.setData(
                                                "tax_rate",
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                            </div>
                            <dl className="space-y-1 text-sm tabular-nums">
                                <div className="flex justify-between">
                                    <dt className="text-muted-foreground">
                                        Subtotal
                                    </dt>
                                    <dd>{rupiah(subtotal)}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="text-muted-foreground">
                                        Diskon
                                    </dt>
                                    <dd>− {rupiah(discount)}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="text-muted-foreground">
                                        Pajak
                                    </dt>
                                    <dd>{rupiah(tax)}</dd>
                                </div>
                                <div className="flex justify-between border-t pt-1 text-base font-semibold">
                                    <dt>Total</dt>
                                    <dd>{rupiah(total)}</dd>
                                </div>
                            </dl>
                        </div>
                    </Card>

                    <Card title="Lingkup dan catatan">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="sm:col-span-2">
                                {label("Lingkup pekerjaan")}
                                <textarea
                                    className={ta + " h-28"}
                                    value={form.data.scope_of_work}
                                    onChange={(e) =>
                                        form.setData(
                                            "scope_of_work",
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div>
                                {label("Jadwal")}
                                <input
                                    className={field}
                                    placeholder="mis. 4–6 minggu"
                                    value={form.data.timeline}
                                    onChange={(e) =>
                                        form.setData("timeline", e.target.value)
                                    }
                                />
                            </div>
                            <div>
                                {label("Catatan investasi")}
                                <input
                                    className={field}
                                    value={form.data.investment_note}
                                    onChange={(e) =>
                                        form.setData(
                                            "investment_note",
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="sm:col-span-2">
                                {label(
                                    "Catatan untuk klien (ikut tercetak di proposal)",
                                )}
                                <textarea
                                    className={ta + " h-20"}
                                    value={form.data.notes}
                                    onChange={(e) =>
                                        form.setData("notes", e.target.value)
                                    }
                                />
                            </div>
                        </div>
                    </Card>

                    <div className="flex justify-end gap-2">
                        <Link
                            href={`/proposals/${proposal.id}`}
                            className={btn("ghost")}
                        >
                            Batal
                        </Link>
                        <button
                            className={btn("primary")}
                            disabled={form.processing}
                        >
                            Simpan perubahan
                        </button>
                    </div>
                </form>
            </Page>
        </>
    );
}

Edit.layout = {
    breadcrumbs: [
        { title: "Proposals", href: "/proposals" },
        { title: "Edit", href: "#" },
    ],
};
