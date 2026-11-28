import { Select2 } from "@/components/select2";
import { Head, Link, router, useForm } from "@inertiajs/react";
import {
    ArrowRight,
    Bot,
    CircleAlert,
    CircleCheck,
    Link2,
    Loader2,
    MapPin,
    Search,
    Sparkles,
} from "lucide-react";
import { useEffect } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    Card,
    Page,
    PageHeader,
    ScoreBadge,
    btn,
    field,
} from "@/components/prospectai/ui";
import {
    AiWindowMeters,
    type AiWindow,
} from "@/components/prospectai/ai-windows";
import { cn } from "@/lib/utils";

type Mode = "auto" | "crawl" | "places";
type ClaudeRun = {
    status: "running" | "done" | "empty" | "failed";
    query: string;
    message?: string;
    created?: number;
    started_at?: string;
    finished_at?: string;
} | null;
type Usage = {
    period: string;
    used: number;
    limit: number;
    remaining: number;
    estimated_cost_usd: number;
    max_possible_cost_usd: number;
};
type Settings = {
    free_quota: number;
    safety_margin: number;
    price_per_1000: number;
    allow_over_free: boolean;
    max_extra_spend_usd: number;
    max_pages: number;
    storage: "safe" | "full";
};
type AutoSettings = {
    auto_enabled: boolean;
    per_run: number;
    per_day: number;
    min_score: number;
    source: "unaudited" | "stale";
    recrawl_days: number;
};
type Auto = {
    settings: AutoSettings;
    used_today: number;
    remaining_today: number;
    eligible: number;
    next_batch: number;
    top: {
        id: number;
        business_name: string;
        city: string | null;
        website_url: string | null;
        lead_score: number;
        score_band: string;
    }[];
};
type Ai = {
    provider: string;
    transport: "cli" | "api";
    model: string;
    profile: string | null;
    available: boolean;
    enabled: boolean;
    remaining: number;
    windows: AiWindow[];
    blocked_reason: string | null;
    est_tokens_per_lead: number;
    max_per_search: number;
};
type Props = {
    ai: Ai;
    claudeRun: ClaudeRun;
    claudeSearch: { max_results: number; est_tokens: number };
    configured: boolean;
    usage: Usage;
    settings: Settings;
    retentionDays: number;
    countries: Record<string, string>;
    defaultCountry: string;
    auto: Auto;
};

const EXAMPLES = [
    "klinik gigi",
    "restoran",
    "toko furniture",
    "bengkel mobil",
    "salon kecantikan",
];

const aiLabel = (ai: Ai) =>
    ai.provider === "claude"
        ? `Claude ${ai.transport === "cli" ? "CLI" : "API"} · ${ai.model}`
        : `${ai.provider} · ${ai.model}`;

/** Why AI cannot run right now, or null when it can. */
const aiBlocker = (ai: Ai): string | null => {
    if (!ai.available) {
        return ai.transport === "cli"
            ? "Claude CLI tidak ditemukan di server. Jalankan php artisan prospectai:claude-check."
            : "API key provider AI belum diisi.";
    }
    if (!ai.enabled) return "AI masih dimatikan di Pengaturan.";
    return ai.blocked_reason;
};

function AiStatusCard({ ai }: { ai: Ai }) {
    const blocker = aiBlocker(ai);

    return (
        <Card title="Mode AI">
            <div className="space-y-3 text-sm">
                <div className="flex items-start gap-2.5">
                    <Bot className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                    <div className="min-w-0">
                        <p className="font-medium">{aiLabel(ai)}</p>
                        <p className="text-xs text-muted-foreground">
                            {ai.transport === "cli"
                                ? `Login langganan, profil ${ai.profile}. Tanpa API key.`
                                : "Memakai API key."}
                        </p>
                    </div>
                    <span
                        className={cn(
                            "ml-auto shrink-0 rounded-full px-2 py-0.5 text-xs font-medium",
                            blocker
                                ? "bg-amber-500/15 text-amber-700"
                                : "bg-emerald-500/15 text-emerald-700",
                        )}
                    >
                        {blocker ? "Belum siap" : "Siap"}
                    </span>
                </div>
                <AiWindowMeters windows={ai.windows} />
                {blocker && <p className="text-xs text-amber-700">{blocker}</p>}
                <p className="text-xs text-muted-foreground">
                    AI dipakai saat mode Otomatis mencari website, saat
                    “Analisis AI setelah audit” dicentang, dan saat membuat
                    proposal. Tempel URL dan crawl tidak memakai AI.{" "}
                    <a
                        href="/settings/prospectai"
                        className="underline underline-offset-2 hover:text-foreground"
                    >
                        Atur batas token
                    </a>
                </p>
            </div>
        </Card>
    );
}

function UsagePanel({ usage, settings }: { usage: Usage; settings: Settings }) {
    const form = useForm({ ...settings });
    const pct =
        usage.limit > 0
            ? Math.min(100, Math.round((usage.used / usage.limit) * 100))
            : 100;
    const warn = pct >= 80;
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put("/discovery/settings", { preserveScroll: true });
    };
    const num =
        "h-9 w-full rounded-lg border bg-background px-3 text-sm tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none";

    return (
        <Card title="Batas & biaya Google Places">
            <div className="space-y-4">
                <div>
                    <div className="mb-1.5 flex items-baseline justify-between text-sm">
                        <span>{`Bulan ${usage.period}`}</span>
                        <span className="text-muted-foreground tabular-nums">
                            {`${usage.used} / ${usage.limit} permintaan`}
                        </span>
                    </div>
                    <div
                        className="h-2 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        aria-valuenow={usage.used}
                        aria-valuemax={usage.limit}
                    >
                        <div
                            className={cn(
                                "h-full rounded-full",
                                warn ? "bg-amber-500" : "bg-brand/70",
                            )}
                            style={{ width: `${pct}%` }}
                        />
                    </div>
                    <p className="mt-1.5 text-xs text-muted-foreground">
                        {`Sisa ${usage.remaining}. Estimasi biaya bulan ini $${usage.estimated_cost_usd.toFixed(2)}; biaya maksimum yang mungkin dengan pengaturan ini $${usage.max_possible_cost_usd.toFixed(2)}.`}
                    </p>
                </div>

                <form onSubmit={save} className="space-y-4 border-t pt-4">
                    <label className="flex items-start gap-2.5 text-sm">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-4"
                            checked={form.data.allow_over_free}
                            onChange={(e) =>
                                form.setData(
                                    "allow_over_free",
                                    e.target.checked,
                                )
                            }
                        />
                        <span>
                            Izinkan melewati kuota gratis
                            <span className="block text-xs text-muted-foreground">
                                Mati (disarankan): pencarian berhenti sebelum
                                kuota gratis habis, jadi tidak ada tagihan dari
                                app ini.
                            </span>
                        </span>
                    </label>

                    {form.data.allow_over_free && (
                        <div>
                            <label className="mb-1 block text-xs font-medium text-muted-foreground">
                                Batas biaya tambahan per bulan (USD)
                            </label>
                            <input
                                className={num}
                                type="number"
                                min={0}
                                step="0.5"
                                value={form.data.max_extra_spend_usd}
                                onChange={(e) =>
                                    form.setData(
                                        "max_extra_spend_usd",
                                        Number(e.target.value),
                                    )
                                }
                            />
                            <p className="mt-1 text-xs text-muted-foreground">
                                Pencarian berhenti setelah perkiraan biaya
                                tambahan mencapai angka ini.
                            </p>
                        </div>
                    )}

                    <fieldset>
                        <legend className="mb-1.5 text-xs font-medium text-muted-foreground">
                            Penyimpanan data dari Google
                        </legend>
                        <div className="space-y-2">
                            {(
                                [
                                    [
                                        "safe",
                                        "Aman (disarankan)",
                                        "Telepon, alamat, rating, dan tautan Maps dihapus otomatis setelah masa simpan.",
                                    ],
                                    [
                                        "full",
                                        "Penuh",
                                        "Semua disimpan tanpa batas waktu. Pilih hanya jika Anda sudah memastikan ketentuan Google mengizinkan.",
                                    ],
                                ] as const
                            ).map(([v, t, d]) => (
                                <label
                                    key={v}
                                    className={cn(
                                        "flex cursor-pointer items-start gap-2.5 rounded-lg border p-2.5 text-sm",
                                        form.data.storage === v &&
                                            "border-foreground/40 bg-accent",
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="storage"
                                        className="mt-0.5"
                                        checked={form.data.storage === v}
                                        onChange={() =>
                                            form.setData("storage", v)
                                        }
                                    />
                                    <span>
                                        {t}
                                        <span className="block text-xs text-muted-foreground">
                                            {d}
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    <details className="text-sm">
                        <summary className="cursor-pointer text-xs text-muted-foreground">
                            Lanjutan
                        </summary>
                        <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                            <div>
                                <label className="mb-1 block text-xs text-muted-foreground">
                                    Kuota gratis / bulan
                                </label>
                                <input
                                    className={num}
                                    type="number"
                                    min={0}
                                    value={form.data.free_quota}
                                    onChange={(e) =>
                                        form.setData(
                                            "free_quota",
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs text-muted-foreground">
                                    Harga per 1.000 permintaan (USD)
                                </label>
                                <input
                                    className={num}
                                    type="number"
                                    min={0}
                                    step="0.5"
                                    value={form.data.price_per_1000}
                                    onChange={(e) =>
                                        form.setData(
                                            "price_per_1000",
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs text-muted-foreground">
                                    Maks. halaman per pencarian (20
                                    bisnis/halaman)
                                </label>
                                <Select2
                                    value={form.data.max_pages}
                                    onChange={(v) =>
                                        form.setData("max_pages", Number(v))
                                    }
                                    searchable={false}
                                    options={[1, 2, 3].map((n) => ({
                                        value: n,
                                        label: `${n} halaman (hingga ${n * 20} bisnis)`,
                                    }))}
                                />
                            </div>
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Isi sesuai daftar harga Google yang berlaku untuk
                            akun Anda; angka bawaan bisa berbeda.
                        </p>
                    </details>

                    <button
                        className={btn("ghost") + " w-full"}
                        disabled={form.processing}
                    >
                        Simpan pengaturan
                    </button>
                </form>

                <p className="text-xs text-muted-foreground">
                    Penghitung ini hanya menghitung permintaan dari aplikasi
                    ini. Pasang juga batas kuota harian dan budget alert di
                    Google Cloud sebagai pengaman utama.
                </p>
            </div>
        </Card>
    );
}

function AutoPanel({ auto }: { auto: Auto }) {
    const form = useForm({ ...auto.settings });
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put("/discovery/auto-crawl/settings", { preserveScroll: true });
    };
    const num =
        "h-9 w-full rounded-lg border bg-background px-3 text-sm tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none";
    const pct =
        auto.settings.per_day > 0
            ? Math.min(
                  100,
                  Math.round((auto.used_today / auto.settings.per_day) * 100),
              )
            : 100;

    return (
        <div className="space-y-5">
            <p className="text-sm text-muted-foreground">
                Sistem memilih sendiri website{" "}
                {auto.settings.source === "stale"
                    ? "yang sudah diaudit tetapi sudah lama (audit ulang), terlama dulu lalu"
                    : "yang belum diaudit,"}{" "}
                <strong className="font-medium text-foreground">
                    dari skor potensi tertinggi dulu
                </strong>
                , dalam batas per jalan dan per hari. Lead tanpa website tidak
                ikut (tidak ada yang di-crawl). Tidak memakai AI.
            </p>

            <div>
                <div className="mb-1.5 flex items-baseline justify-between text-sm">
                    <span>Hari ini</span>
                    <span className="text-muted-foreground tabular-nums">
                        {`${auto.used_today} / ${auto.settings.per_day} audit`}
                    </span>
                </div>
                <div
                    className="h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-valuenow={auto.used_today}
                    aria-valuemax={auto.settings.per_day}
                >
                    <div
                        className={cn(
                            "h-full rounded-full",
                            pct >= 80 ? "bg-amber-500" : "bg-brand/70",
                        )}
                        style={{ width: `${pct}%` }}
                    />
                </div>
                <p className="mt-1.5 text-xs text-muted-foreground">
                    {`${auto.eligible} website menunggu. Jalan berikutnya: ${auto.next_batch} teratas.`}
                </p>
            </div>

            {auto.top.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {auto.top.map((l) => (
                        <li
                            key={l.id}
                            className="flex items-center justify-between gap-3 px-3 py-2 text-sm"
                        >
                            <span className="min-w-0">
                                <span className="block truncate font-medium">
                                    {l.business_name}
                                </span>
                                <span className="block truncate text-xs text-muted-foreground">
                                    {l.website_url?.replace(
                                        /^https?:\/\/(www\.)?/,
                                        "",
                                    )}
                                    {l.city ? ` · ${l.city}` : ""}
                                </span>
                            </span>
                            <ScoreBadge
                                score={l.lead_score}
                                band={l.score_band}
                            />
                        </li>
                    ))}
                </ul>
            )}

            <button
                type="button"
                className={btn("primary") + " w-full sm:w-auto"}
                disabled={auto.next_batch < 1}
                onClick={() =>
                    router.post(
                        "/discovery/auto-crawl/run",
                        {},
                        { preserveScroll: true },
                    )
                }
            >
                <Sparkles className="size-4" /> Audit {auto.next_batch} teratas
                sekarang
            </button>

            <form onSubmit={save} className="space-y-4 border-t pt-4">
                <label className="flex items-start gap-2.5 text-sm">
                    <input
                        type="checkbox"
                        className="mt-0.5 size-4"
                        checked={form.data.auto_enabled}
                        onChange={(e) =>
                            form.setData("auto_enabled", e.target.checked)
                        }
                    />
                    <span>
                        Jalankan otomatis tiap jam
                        <span className="block text-xs text-muted-foreground">
                            Mati (bawaan): hanya jalan saat Anda menekan tombol.
                            Butuh{" "}
                            <code className="rounded bg-muted px-1">
                                schedule:work
                            </code>{" "}
                            atau cron di server.
                        </span>
                    </span>
                </label>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label className="mb-1 block text-xs text-muted-foreground">
                            Sumber website
                        </label>
                        <select
                            className={num}
                            value={form.data.source}
                            onChange={(e) =>
                                form.setData(
                                    "source",
                                    e.target.value as AutoSettings["source"],
                                )
                            }
                        >
                            <option value="unaudited">
                                Belum pernah diaudit
                            </option>
                            <option value="stale">
                                Sudah diaudit, perlu diperbarui
                            </option>
                        </select>
                    </div>
                    {form.data.source === "stale" && (
                        <div>
                            <label className="mb-1 block text-xs text-muted-foreground">
                                Audit ulang setelah (hari)
                            </label>
                            <input
                                className={num}
                                type="number"
                                min={7}
                                max={365}
                                value={form.data.recrawl_days}
                                onChange={(e) =>
                                    form.setData(
                                        "recrawl_days",
                                        Number(e.target.value),
                                    )
                                }
                            />
                        </div>
                    )}
                </div>
                <div className="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label className="mb-1 block text-xs text-muted-foreground">
                            Maks. per jalan
                        </label>
                        <input
                            className={num}
                            type="number"
                            min={1}
                            max={50}
                            value={form.data.per_run}
                            onChange={(e) =>
                                form.setData("per_run", Number(e.target.value))
                            }
                        />
                    </div>
                    <div>
                        <label className="mb-1 block text-xs text-muted-foreground">
                            Maks. per hari
                        </label>
                        <input
                            className={num}
                            type="number"
                            min={1}
                            max={500}
                            value={form.data.per_day}
                            onChange={(e) =>
                                form.setData("per_day", Number(e.target.value))
                            }
                        />
                    </div>
                    <div>
                        <label className="mb-1 block text-xs text-muted-foreground">
                            Skor minimum
                        </label>
                        <input
                            className={num}
                            type="number"
                            min={0}
                            max={100}
                            value={form.data.min_score}
                            onChange={(e) =>
                                form.setData(
                                    "min_score",
                                    Number(e.target.value),
                                )
                            }
                        />
                    </div>
                </div>
                <p className="text-xs text-muted-foreground">
                    Batas harian membatasi jalan otomatis dan tombol di atas.
                    Audit manual satu lead tetap boleh, tetapi ikut dihitung.
                    Sebelum diaudit, skor hanya berdasar ulasan dan kontak, jadi
                    skor penuh baru muncul setelah audit.
                </p>
                <button className={btn("ghost")} disabled={form.processing}>
                    Simpan pengaturan audit
                </button>
            </form>
        </div>
    );
}

/** Live status of the last "Cari otomatis" run; polled while Claude is searching. */
function RunBanner({ run }: { run: NonNullable<ClaudeRun> }) {
    const tone =
        run.status === "running"
            ? "border-brand/30 bg-brand/5"
            : run.status === "done"
              ? "border-emerald-500/30 bg-emerald-500/10"
              : "border-amber-500/30 bg-amber-500/10";

    return (
        <div
            className={cn(
                "flex items-start gap-3 rounded-xl border p-4 text-sm",
                tone,
            )}
            role="status"
            aria-live="polite"
        >
            {run.status === "running" ? (
                <Loader2 className="mt-0.5 size-4 shrink-0 animate-spin text-brand" />
            ) : run.status === "done" ? (
                <CircleCheck className="mt-0.5 size-4 shrink-0 text-emerald-600" />
            ) : (
                <CircleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
            )}
            <div className="min-w-0 flex-1">
                <p className="font-medium">
                    {run.status === "running"
                        ? `Claude sedang mencari “${run.query}”…`
                        : `Pencarian “${run.query}” selesai`}
                </p>
                <p className="text-muted-foreground">
                    {run.status === "running"
                        ? "Biasanya 20–60 detik. Halaman ini diperbarui sendiri; Anda boleh pindah halaman."
                        : run.message}
                </p>
            </div>
            {run.status === "done" && (
                <Link href="/leads" className={btn("ghost") + " shrink-0"}>
                    Lihat lead
                </Link>
            )}
        </div>
    );
}

export default function Discovery({
    ai,
    claudeRun,
    claudeSearch,
    configured,
    usage,
    settings,
    retentionDays,
    countries,
    defaultCountry,
    auto,
}: Props) {
    const aiBlocked = aiBlocker(ai);
    const form = useForm<{
        mode: Mode;
        query: string;
        limit: number;
        urls: string;
        country_code: string;
        city: string;
        engine: string;
        confirm_authorized: boolean;
        ai_analyze: boolean;
        ai_min_score: number;
        ai_max: number;
    }>({
        mode: aiBlocked ? "crawl" : "auto",
        query: "",
        limit: 10,
        urls: "",
        country_code: defaultCountry,
        city: "",
        engine: "builtin",
        confirm_authorized: false,
        ai_analyze: false,
        ai_min_score: 50,
        ai_max: 10,
    });
    const mode = form.data.mode;
    const running = claudeRun?.status === "running";

    // While Claude searches, refresh only the run status (and the audit queue it feeds).
    useEffect(() => {
        if (!running) return;
        const t = setInterval(
            () => router.reload({ only: ["claudeRun", "auto", "ai"] }),
            4000,
        );
        return () => clearInterval(t);
    }, [running]);

    const blocked =
        (mode === "auto" && (!!aiBlocked || running)) ||
        (mode === "places" && (!configured || usage.remaining < 1));
    const aiOn = form.data.ai_analyze && !aiBlocked;
    const aiBudget = form.data.ai_max * ai.est_tokens_per_lead;
    const limits = [20, 40, 60].filter((n) => n <= settings.max_pages * 20);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post("/discovery/search", { preserveScroll: true });
    };

    const tabs: {
        value: Mode;
        label: string;
        hint: string;
        icon: ReactNode;
    }[] = [
        {
            value: "auto",
            label: "Otomatis",
            hint: "Claude mencari website",
            icon: <Sparkles className="size-4" />,
        },
        {
            value: "crawl",
            label: "Tempel URL",
            hint: "Daftar Anda sendiri",
            icon: <Link2 className="size-4" />,
        },
        ...(configured
            ? [
                  {
                      value: "places" as Mode,
                      label: "Google Business",
                      hint: "Profil bisnis Google (kuota API)",
                      icon: <MapPin className="size-4" />,
                  },
              ]
            : []),
    ];

    const pipeline = [
        mode === "auto"
            ? "Claude cari website"
            : mode === "crawl"
              ? "Daftar URL"
              : "Cari di Google Business",
        "Simpan lead + skor",
        "Crawl & audit",
        ...(aiOn ? [`Analisis AI (skor ≥ ${form.data.ai_min_score})`] : []),
    ];

    const location = (
        <div className="grid gap-4 sm:grid-cols-2">
            <div>
                <label
                    htmlFor="city"
                    className="mb-1.5 block text-xs font-medium text-muted-foreground"
                >
                    Kota / kabupaten
                </label>
                <input
                    id="city"
                    className={field}
                    placeholder="mis. Bandung"
                    value={form.data.city}
                    onChange={(e) => form.setData("city", e.target.value)}
                    maxLength={80}
                />
            </div>
            <div>
                <label
                    htmlFor="country"
                    className="mb-1.5 block text-xs font-medium text-muted-foreground"
                >
                    Negara
                </label>
                <Select2
                    id="country"
                    value={form.data.country_code}
                    onChange={(v) => form.setData("country_code", v)}
                    placeholder="Semua negara"
                    clearable
                    options={Object.entries(countries).map(([code, name]) => ({
                        value: code,
                        label: name,
                    }))}
                />
            </div>
        </div>
    );

    return (
        <>
            <Head title="Discover" />
            <Page>
                <PageHeader
                    eyebrow="Cari klien"
                    title="Cari bisnis"
                    description="Tulis jenis bisnis dan kotanya. Claude mencari website mereka, lalu sistem mengaudit dan memberi skor. Punya daftar sendiri? Pakai Tempel URL."
                />

                {claudeRun && <RunBanner run={claudeRun} />}

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Card>
                            <form onSubmit={submit} className="space-y-6">
                                <div
                                    className="grid gap-2 sm:auto-cols-fr sm:grid-flow-col"
                                    role="tablist"
                                    aria-label="Cara mencari"
                                >
                                    {tabs.map((t) => (
                                        <button
                                            key={t.value}
                                            type="button"
                                            role="tab"
                                            aria-selected={mode === t.value}
                                            onClick={() =>
                                                form.setData("mode", t.value)
                                            }
                                            className={cn(
                                                "flex items-center gap-3 rounded-xl border p-3 text-left text-sm transition-colors",
                                                mode === t.value
                                                    ? "border-primary/60 bg-primary/5 ring-1 ring-primary/30"
                                                    : "hover:bg-accent/50",
                                            )}
                                        >
                                            <span
                                                className={cn(
                                                    "flex size-8 shrink-0 items-center justify-center rounded-lg",
                                                    mode === t.value
                                                        ? "bg-primary text-primary-foreground"
                                                        : "bg-muted text-muted-foreground",
                                                )}
                                            >
                                                {t.icon}
                                            </span>
                                            <span className="min-w-0">
                                                <span className="block font-medium">
                                                    {t.label}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {t.hint}
                                                </span>
                                            </span>
                                        </button>
                                    ))}
                                </div>

                                {mode === "auto" && (
                                    <div className="space-y-4">
                                        {aiBlocked && (
                                            <div className="flex gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm">
                                                <CircleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                                <p>
                                                    {aiBlocked}{" "}
                                                    <Link
                                                        href="/settings/prospectai"
                                                        className="underline underline-offset-2"
                                                    >
                                                        Buka Integrasi
                                                    </Link>
                                                    , atau pakai Tempel URL yang
                                                    tidak butuh AI.
                                                </p>
                                            </div>
                                        )}
                                        <div>
                                            <label
                                                htmlFor="q"
                                                className="mb-1.5 block text-sm font-medium"
                                            >
                                                Jenis bisnis
                                            </label>
                                            <input
                                                id="q"
                                                className={field}
                                                placeholder="mis. klinik gigi"
                                                value={form.data.query}
                                                onChange={(e) =>
                                                    form.setData(
                                                        "query",
                                                        e.target.value,
                                                    )
                                                }
                                                required
                                                maxLength={250}
                                            />
                                            {form.errors.query && (
                                                <p className="mt-1.5 text-sm text-destructive">
                                                    {form.errors.query}
                                                </p>
                                            )}
                                            <div className="mt-2 flex flex-wrap gap-1.5">
                                                {EXAMPLES.map((ex) => (
                                                    <button
                                                        type="button"
                                                        key={ex}
                                                        onClick={() =>
                                                            form.setData(
                                                                "query",
                                                                ex,
                                                            )
                                                        }
                                                        className="rounded-full border px-2.5 py-1 text-xs text-muted-foreground hover:bg-accent hover:text-foreground"
                                                    >
                                                        {ex}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                        {location}
                                        <div className="grid items-end gap-4 sm:grid-cols-2">
                                            <div>
                                                <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                                    Jumlah bisnis dicari
                                                </label>
                                                <Select2
                                                    value={form.data.limit}
                                                    onChange={(v) =>
                                                        form.setData(
                                                            "limit",
                                                            Number(v),
                                                        )
                                                    }
                                                    searchable={false}
                                                    options={[5, 10, 15, 20]
                                                        .filter(
                                                            (n) =>
                                                                n <=
                                                                claudeSearch.max_results,
                                                        )
                                                        .map((n) => ({
                                                            value: n,
                                                            label: `hingga ${n} bisnis`,
                                                        }))}
                                                />
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                {`±${claudeSearch.est_tokens.toLocaleString("id-ID")} token per pencarian (sisa ${ai.remaining.toLocaleString("id-ID")}). Hanya website milik bisnisnya sendiri; direktori, marketplace, dan media sosial dibuang. Lead yang sudah ada dilewati.`}
                                            </p>
                                        </div>
                                    </div>
                                )}

                                {mode === "crawl" && (
                                    <div>
                                        <label
                                            htmlFor="urls"
                                            className="mb-1.5 block text-sm font-medium"
                                        >
                                            Daftar website
                                        </label>
                                        <textarea
                                            id="urls"
                                            rows={7}
                                            className="w-full rounded-lg border bg-background px-3 py-2 font-mono text-sm placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            placeholder={
                                                "https://tokomaju.co.id\nKlinik Senyum, klinik-senyum.com\nBengkel Jaya | https://bengkeljaya.id"
                                            }
                                            value={form.data.urls}
                                            onChange={(e) =>
                                                form.setData(
                                                    "urls",
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        {form.errors.urls && (
                                            <p className="mt-1.5 text-sm text-destructive">
                                                {form.errors.urls}
                                            </p>
                                        )}
                                        <p className="mt-1.5 text-xs text-muted-foreground">
                                            Satu per baris, maks. 50. Format
                                            bebas: URL saja, atau “Nama, URL”.
                                            Tanpa AI dan tanpa biaya.
                                        </p>
                                    </div>
                                )}

                                {mode === "places" && (
                                    <div className="space-y-4">
                                        <div>
                                            <label
                                                htmlFor="qp"
                                                className="mb-1.5 block text-sm font-medium"
                                            >
                                                Jenis bisnis
                                            </label>
                                            <input
                                                id="qp"
                                                className={field}
                                                placeholder="mis. klinik gigi"
                                                value={form.data.query}
                                                onChange={(e) =>
                                                    form.setData(
                                                        "query",
                                                        e.target.value,
                                                    )
                                                }
                                                required
                                                maxLength={250}
                                            />
                                            {form.errors.query && (
                                                <p className="mt-1.5 text-sm text-destructive">
                                                    {form.errors.query}
                                                </p>
                                            )}
                                        </div>
                                        {location}
                                        <div className="grid items-end gap-4 sm:grid-cols-2">
                                            <div>
                                                <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                                    Jumlah hasil
                                                </label>
                                                <Select2
                                                    value={form.data.limit}
                                                    onChange={(v) =>
                                                        form.setData(
                                                            "limit",
                                                            Number(v),
                                                        )
                                                    }
                                                    searchable={false}
                                                    options={limits.map(
                                                        (n) => ({
                                                            value: n,
                                                            label: `${n} bisnis`,
                                                        }),
                                                    )}
                                                />
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                {usage.remaining < 1
                                                    ? "Kuota Google Places bulan ini habis."
                                                    : `Memakai sampai ${Math.ceil(form.data.limit / 20)} permintaan API (sisa ${usage.remaining}).`}
                                            </p>
                                        </div>
                                    </div>
                                )}

                                <section className="space-y-3 border-t pt-5">
                                    <h3 className="text-sm font-medium">
                                        Setelah ditemukan
                                    </h3>
                                    <ol
                                        className="flex flex-wrap items-center gap-1.5 text-xs"
                                        aria-label="Yang akan terjadi"
                                    >
                                        {pipeline.map((s, i) => (
                                            <li
                                                key={s}
                                                className="flex items-center gap-1.5"
                                            >
                                                {i > 0 && (
                                                    <ArrowRight className="size-3 text-muted-foreground" />
                                                )}
                                                <span
                                                    className={cn(
                                                        "rounded-md border px-2 py-0.5",
                                                        s.startsWith(
                                                            "Analisis AI",
                                                        ) ||
                                                            s.startsWith(
                                                                "Claude",
                                                            )
                                                            ? "border-brand/40 bg-brand/10 text-foreground"
                                                            : "text-muted-foreground",
                                                    )}
                                                >
                                                    {s}
                                                </span>
                                            </li>
                                        ))}
                                    </ol>

                                    <div
                                        className={cn(
                                            "rounded-xl border p-4 transition-colors",
                                            aiOn
                                                ? "border-brand/40 bg-brand/5"
                                                : "bg-muted/30",
                                        )}
                                    >
                                        <label className="flex items-start gap-2.5 text-sm">
                                            <input
                                                type="checkbox"
                                                className="mt-1 size-4 accent-[var(--brand)]"
                                                checked={form.data.ai_analyze}
                                                disabled={!!aiBlocked}
                                                onChange={(e) =>
                                                    form.setData(
                                                        "ai_analyze",
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                            <span className="min-w-0">
                                                <span className="font-medium">
                                                    Analisis AI setelah audit
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    Claude merangkum masalah dan
                                                    peluang tiap website.
                                                    Hasilnya dipakai lagi saat
                                                    membuat proposal, jadi tidak
                                                    bayar dua kali.
                                                </span>
                                            </span>
                                        </label>
                                        {aiOn && (
                                            <div className="mt-4 grid gap-4 border-t pt-4 sm:grid-cols-2">
                                                <div>
                                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                                        Hanya bila skor setelah
                                                        audit ≥
                                                    </label>
                                                    <Select2
                                                        value={
                                                            form.data
                                                                .ai_min_score
                                                        }
                                                        onChange={(v) =>
                                                            form.setData(
                                                                "ai_min_score",
                                                                Number(v),
                                                            )
                                                        }
                                                        searchable={false}
                                                        options={[
                                                            0, 30, 40, 50, 60,
                                                            70,
                                                        ].map((n) => ({
                                                            value: n,
                                                            label:
                                                                n === 0
                                                                    ? "Semua lead"
                                                                    : `${n} (${n >= 60 ? "prospek kuat" : "prospek sedang ke atas"})`,
                                                        }))}
                                                    />
                                                </div>
                                                <div>
                                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                                        Maks. lead dianalisis
                                                    </label>
                                                    <Select2
                                                        value={form.data.ai_max}
                                                        onChange={(v) =>
                                                            form.setData(
                                                                "ai_max",
                                                                Number(v),
                                                            )
                                                        }
                                                        searchable={false}
                                                        options={[5, 10, 15, 25]
                                                            .filter(
                                                                (n) =>
                                                                    n <=
                                                                    ai.max_per_search,
                                                            )
                                                            .map((n) => ({
                                                                value: n,
                                                                label: `${n} lead`,
                                                            }))}
                                                    />
                                                </div>
                                                <p className="text-xs text-muted-foreground sm:col-span-2">
                                                    {`Paling banyak ±${aiBudget.toLocaleString("id-ID")} token. Bila kuota habis atau AI dimatikan, analisis dilewati tanpa biaya.`}
                                                </p>
                                            </div>
                                        )}
                                    </div>

                                    <label className="flex items-start gap-2.5 text-sm">
                                        <input
                                            type="checkbox"
                                            className="mt-1 size-4 accent-[var(--brand)]"
                                            checked={
                                                form.data.confirm_authorized
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    "confirm_authorized",
                                                    e.target.checked,
                                                )
                                            }
                                        />
                                        <span>
                                            Saya berhak memeriksa website yang
                                            ditemukan. Crawler hanya membaca
                                            halaman publik, mengikuti
                                            robots.txt, dan berjalan 1 website
                                            per 20 detik.
                                        </span>
                                    </label>
                                    {form.errors.confirm_authorized && (
                                        <p className="text-xs text-destructive">
                                            {form.errors.confirm_authorized}
                                        </p>
                                    )}

                                    <details className="text-sm">
                                        <summary className="cursor-pointer text-xs text-muted-foreground">
                                            Lanjutan
                                        </summary>
                                        <div className="mt-3 sm:max-w-xs">
                                            <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                                Mesin crawl
                                            </label>
                                            <Select2
                                                value={form.data.engine}
                                                onChange={(v) =>
                                                    form.setData(
                                                        "engine",
                                                        v || "builtin",
                                                    )
                                                }
                                                searchable={false}
                                                options={[
                                                    {
                                                        value: "builtin",
                                                        label: "Bawaan (ringan, berurutan)",
                                                    },
                                                    {
                                                        value: "spatie",
                                                        label: "Spatie Crawler (paralel, lebih cepat)",
                                                    },
                                                ]}
                                            />
                                        </div>
                                    </details>
                                </section>

                                <div className="flex justify-end border-t pt-5">
                                    <button
                                        className={
                                            btn("primary") + " w-full sm:w-auto"
                                        }
                                        disabled={form.processing || blocked}
                                    >
                                        {mode === "auto" ? (
                                            <Sparkles className="size-4" />
                                        ) : (
                                            <Search className="size-4" />
                                        )}
                                        {form.processing
                                            ? "Memproses…"
                                            : mode === "auto"
                                              ? running
                                                  ? "Claude sedang mencari…"
                                                  : "Cari dengan Claude"
                                              : mode === "crawl"
                                                ? "Simpan & audit"
                                                : "Cari & audit"}
                                    </button>
                                </div>
                            </form>
                        </Card>

                        <Card title="Catatan">
                            <ul className="list-disc space-y-1.5 pl-4 text-sm text-muted-foreground">
                                <li>
                                    Bisnis dengan banyak ulasan tetapi website
                                    lemah biasanya prospek terbaik.
                                </li>
                                <li>
                                    Hasil Claude bisa keliru; website yang tidak
                                    bisa dibuka akan gagal di tahap crawl dan
                                    tidak ikut dinilai.
                                </li>
                                {configured && (
                                    <li>{`Data dari Google Places (telepon, alamat, rating) dihapus otomatis setelah ${retentionDays} hari pada mode penyimpanan aman.`}</li>
                                )}
                            </ul>
                        </Card>
                    </div>

                    <div className="space-y-6 lg:col-span-1">
                        <AiStatusCard ai={ai} />
                        <Card title="Audit ulang otomatis">
                            <details>
                                <summary className="cursor-pointer text-sm text-muted-foreground">
                                    {`Audit lead yang sudah ada, skor tertinggi dulu · ${auto.eligible} menunggu`}
                                </summary>
                                <div className="mt-4">
                                    <AutoPanel auto={auto} />
                                </div>
                            </details>
                        </Card>
                        {configured && (
                            <UsagePanel usage={usage} settings={settings} />
                        )}
                    </div>
                </div>
            </Page>
        </>
    );
}

Discovery.layout = { breadcrumbs: [{ title: "Discover", href: "/discovery" }] };
