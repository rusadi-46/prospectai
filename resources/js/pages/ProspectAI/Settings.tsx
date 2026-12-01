import { Head, useForm } from "@inertiajs/react";
import {
    Bot,
    CircleAlert,
    CircleCheck,
    FolderCheck,
    FolderX,
    Mail,
    MapPin,
    Terminal,
} from "lucide-react";
import type { FormEvent, ReactNode } from "react";
import { AiWindowMeters, type AiWindow } from "@/components/prospectai/ai-windows";
import { Card, Page, PageHeader, btn } from "@/components/prospectai/ui";
import { cn } from "@/lib/utils";

type AiSettings = {
    enabled: boolean;
    five_hour_token_cap: number;
    weekly_token_cap: number;
    max_output_tokens: number;
    max_input_chars: number;
    cache_days: number;
};
type AiUsage = {
    period: string;
    enabled: boolean;
    windows: AiWindow[];
    remaining: number;
    blocked_reason: string | null;
    month_tokens: number;
    month_requests: number;
    avg_tokens_per_request: number | null;
};
type AiRoute = {
    key: string;
    label: string;
    env: string;
    backend: string;
    model: string;
    profile: string;
    available: boolean;
    daily?: { used: number; limit: number };
};
type CliProfile = {
    name: string;
    dir: string;
    exists: boolean;
    active: boolean;
    requests: number;
    tokens: number;
    last_used_at: string | null;
};
type ProfileUsage = {
    profile: string;
    requests: number;
    tokens: number;
    last_used_at: string | null;
};
type Props = {
    integrations: Record<string, boolean>;
    defaultProvider: string;
    ai: { settings: AiSettings; usage: AiUsage };
    aiRoutes: AiRoute[];
    cliProfiles: CliProfile[];
    profileUsage: ProfileUsage[];
    company: Company;
    extras: { pagespeed: boolean; free_audit_url: string | null };
};
type Company = {
    name: string | null;
    email: string | null;
    phone: string | null;
    website: string | null;
    about: string | null;
    strengths: string[];
    portfolio: string[];
    testimonials: { quote: string; author: string }[];
};

/** Sender identity + social proof, printed on every proposal (cover, "Mengapa memilih kami", signature). */
function CompanyCard({ company }: { company: Company }) {
    const form = useForm({
        name: company.name ?? "",
        email: company.email ?? "",
        phone: company.phone ?? "",
        website: company.website ?? "",
        about: company.about ?? "",
        strengths: (company.strengths ?? []).join("\n"),
        portfolio: company.portfolio.join("\n"),
        testimonials: company.testimonials.length
            ? company.testimonials
            : [{ quote: "", author: "" }],
    });
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            strengths: d.strengths
                .split("\n")
                .map((l) => l.trim())
                .filter(Boolean),
            portfolio: d.portfolio
                .split("\n")
                .map((l) => l.trim())
                .filter(Boolean),
            testimonials: d.testimonials.filter((t) => t.quote.trim()),
        }));
        form.put("/settings/prospectai/company", { preserveScroll: true });
    };
    const box = num.replace("tabular-nums", "");
    const input = (
        k: "name" | "email" | "phone" | "website",
        label: string,
        placeholder = "",
    ) => (
        <div>
            <label className="mb-1 block text-xs font-medium text-muted-foreground">
                {label}
            </label>
            <input
                className={box}
                value={form.data[k]}
                placeholder={placeholder}
                onChange={(e) => form.setData(k, e.target.value)}
            />
            {form.errors[k] && (
                <p className="mt-1 text-xs text-destructive">
                    {form.errors[k]}
                </p>
            )}
        </div>
    );
    const ta =
        "w-full rounded-lg border bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none";
    const setT = (
        i: number,
        patch: Partial<{ quote: string; author: string }>,
    ) =>
        form.setData(
            "testimonials",
            form.data.testimonials.map((x, j) =>
                j === i ? { ...x, ...patch } : x,
            ),
        );

    return (
        <Card title="Profil perusahaan untuk proposal">
            <form onSubmit={save} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    {input(
                        "name",
                        "Nama perusahaan / brand",
                        "mis. Studio Web Anda",
                    )}
                    {input("website", "Website", "mis. studioanda.com")}
                    {input("email", "Email kontak")}
                    {input("phone", "Telepon / WhatsApp")}
                </div>
                <div>
                    <label className="mb-1 block text-xs font-medium text-muted-foreground">
                        Tentang kami (2–4 kalimat)
                    </label>
                    <textarea
                        className={ta}
                        rows={3}
                        maxLength={1500}
                        value={form.data.about}
                        onChange={(e) => form.setData("about", e.target.value)}
                        placeholder="Siapa Anda, sudah berapa lama, untuk jenis bisnis apa, dan apa yang membedakan Anda."
                    />
                </div>
                <div>
                    <label className="mb-1 block text-xs font-medium text-muted-foreground">
                        Keunggulan (satu per baris, maks. 8) — tampil sebagai
                        poin “Mengapa memilih kami”
                    </label>
                    <textarea
                        className={ta}
                        rows={4}
                        value={form.data.strengths}
                        onChange={(e) =>
                            form.setData("strengths", e.target.value)
                        }
                        placeholder={
                            "Berpengalaman membangun website WordPress untuk bisnis lokal\nLaporan progres bulanan yang transparan\nDukungan setelah website live"
                        }
                    />
                </div>
                <div>
                    <label className="mb-1 block text-xs font-medium text-muted-foreground">
                        Portofolio (satu per baris, maks. 10)
                    </label>
                    <textarea
                        className={ta}
                        rows={3}
                        value={form.data.portfolio}
                        onChange={(e) =>
                            form.setData("portfolio", e.target.value)
                        }
                        placeholder={
                            "Website Klinik Senyum (klinik-senyum.com)\nSEO lokal Bengkel Jaya"
                        }
                    />
                </div>
                <fieldset className="space-y-2">
                    <legend className="mb-1 text-xs font-medium text-muted-foreground">
                        Testimoni klien (maks. 6)
                    </legend>
                    {form.data.testimonials.map((t, i) => (
                        <div
                            key={i}
                            className="grid gap-2 sm:grid-cols-[1fr_12rem]"
                        >
                            <input
                                className={box}
                                placeholder="Kutipan testimoni"
                                value={t.quote}
                                onChange={(e) =>
                                    setT(i, { quote: e.target.value })
                                }
                            />
                            <input
                                className={box}
                                placeholder="Nama, bisnis"
                                value={t.author}
                                onChange={(e) =>
                                    setT(i, { author: e.target.value })
                                }
                            />
                        </div>
                    ))}
                    {form.data.testimonials.length < 6 && (
                        <button
                            type="button"
                            className="text-xs text-muted-foreground underline underline-offset-2"
                            onClick={() =>
                                form.setData("testimonials", [
                                    ...form.data.testimonials,
                                    { quote: "", author: "" },
                                ])
                            }
                        >
                            + Tambah testimoni
                        </button>
                    )}
                </fieldset>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-xs text-muted-foreground">
                        Bagian “Mengapa memilih kami” hanya tercetak bila ada
                        isinya. Isi hanya fakta yang benar.
                    </p>
                    <button
                        className={btn("primary")}
                        disabled={form.processing}
                    >
                        Simpan profil
                    </button>
                </div>
            </form>
        </Card>
    );
}

/** Speed score/screenshot and the public free-audit page: what is on, and how to turn it on. */
function ExtrasCard({
    extras,
}: {
    extras: { pagespeed: boolean; free_audit_url: string | null };
}) {
    return (
        <Card title="Fitur pendukung">
            <ul className="space-y-3 text-sm">
                <li className="flex items-start justify-between gap-3">
                    <span className="min-w-0 break-words">
                        <span className="block font-medium">
                            Skor kecepatan & screenshot (PageSpeed Insights)
                        </span>
                        <span className="block text-xs text-muted-foreground">
                            {extras.pagespeed
                                ? "Aktif: dijalankan otomatis setelah setiap audit, hasilnya masuk ke proposal."
                                : "Butuh API key gratis dari Google Cloud (PROSPECTAI_PAGESPEED_KEY di konfigurasi server)."}
                        </span>
                    </span>
                    <Pill ok={extras.pagespeed}>
                        {extras.pagespeed ? "Aktif" : "Belum diatur"}
                    </Pill>
                </li>
                <li className="flex items-start justify-between gap-3">
                    <span className="min-w-0">
                        <span className="block font-medium">
                            Halaman audit website gratis
                        </span>
                        <span className="block text-xs text-muted-foreground">
                            {extras.free_audit_url
                                ? "Bagikan di bio Instagram, iklan, atau website Anda. Pengunjung yang mengisi otomatis menjadi lead."
                                : "Nonaktif (PROSPECTAI_FREE_AUDIT_ENABLED=false)."}
                        </span>
                        {extras.free_audit_url && (
                            <a
                                href={extras.free_audit_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="block truncate font-mono text-xs underline underline-offset-2"
                            >
                                {extras.free_audit_url}
                            </a>
                        )}
                    </span>
                    <Pill ok={!!extras.free_audit_url}>
                        {extras.free_audit_url ? "Aktif" : "Mati"}
                    </Pill>
                </li>
            </ul>
        </Card>
    );
}

const OTHER: Record<string, { label: string; desc: string; icon: ReactNode }> =
    {
        google_places: {
            label: "Google Places",
            desc: "Pencarian bisnis di menu Discover.",
            icon: <MapPin className="size-4" />,
        },
        claude: {
            label: "Claude",
            desc: "CLI login atau API key, lihat Profil AI di atas.",
            icon: <Bot className="size-4" />,
        },
        openai: {
            label: "OpenAI-compatible",
            desc: "Opsional, butuh API key.",
            icon: <Bot className="size-4" />,
        },
        opencode: {
            label: "OpenCode",
            desc: "Opsional, butuh API key.",
            icon: <Bot className="size-4" />,
        },
        mail: {
            label: "Email SMTP",
            desc: "Pengiriman email nyata (bukan log).",
            icon: <Mail className="size-4" />,
        },
    };
const num =
    "h-9 w-full rounded-lg border bg-background px-3 text-sm tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none";
const nf = (n: number) => new Intl.NumberFormat("id-ID").format(n);
const when = (iso: string | null) =>
    iso
        ? new Intl.DateTimeFormat("id-ID", {
              day: "numeric",
              month: "short",
              hour: "2-digit",
              minute: "2-digit",
          }).format(new Date(iso))
        : "belum pernah";

function Pill({ ok, children }: { ok: boolean; children: ReactNode }) {
    return (
        <span
            className={cn(
                "inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium",
                ok
                    ? "bg-emerald-500/15 text-emerald-700"
                    : "bg-amber-500/15 text-amber-700",
            )}
        >
            {ok ? (
                <CircleCheck className="size-3.5" />
            ) : (
                <CircleAlert className="size-3.5" />
            )}
            {children}
        </span>
    );
}

function ProfilesCard({
    routes,
    cli,
    usage,
    aiUsage,
}: {
    routes: AiRoute[];
    cli: CliProfile[];
    usage: ProfileUsage[];
    aiUsage: AiUsage;
}) {
    const byProfile = Object.fromEntries(usage.map((u) => [u.profile, u]));
    const activeProfiles = new Set(routes.map((r) => r.profile));

    return (
        <Card title="Profil AI">
            <div className="space-y-6">
                <div className="flex flex-wrap items-baseline justify-between gap-2 rounded-lg bg-muted/40 px-3 py-2.5 text-sm">
                    <span>
                        {aiUsage.enabled ? "AI aktif" : "AI dimatikan"} · sisa{" "}
                        <strong className="font-semibold tabular-nums">
                            {nf(aiUsage.remaining)}
                        </strong>{" "}
                        token sebelum batas
                    </span>
                    <span className="text-xs text-muted-foreground">
                        Batas dipakai bersama oleh semua profil.
                    </span>
                </div>

                <section>
                    <h3 className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        Dipakai oleh fitur
                    </h3>
                    <ul className="divide-y rounded-lg border">
                        {routes.map((r) => {
                            const u = byProfile[r.profile];

                            return (
                                <li key={r.key} className="space-y-2 p-3">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="text-sm font-medium">
                                                {r.label}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {r.backend} · {r.model} ·{" "}
                                                <code className="rounded bg-muted px-1">
                                                    {r.profile}
                                                </code>
                                            </p>
                                        </div>
                                        <Pill ok={r.available}>
                                            {r.available
                                                ? "Siap"
                                                : "Belum diatur"}
                                        </Pill>
                                    </div>
                                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground tabular-nums">
                                        <span>
                                            {`Profil ini bulan ini: ${nf(u?.tokens ?? 0)} token, ${nf(u?.requests ?? 0)} permintaan`}
                                        </span>
                                        {r.daily && (
                                            <span>
                                                {`Skill hari ini: ${r.daily.used} / ${r.daily.limit} (sisa ${Math.max(0, r.daily.limit - r.daily.used)})`}
                                            </span>
                                        )}
                                        <span>
                                            Ubah lewat{" "}
                                            <code className="rounded bg-muted px-1">
                                                {r.env}
                                            </code>
                                        </span>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </section>

                <section>
                    <h3 className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        Login Claude CLI
                    </h3>
                    <ul className="grid gap-2 sm:grid-cols-2">
                        {cli.map((p) => (
                            <li
                                key={p.name}
                                className={cn(
                                    "space-y-2 rounded-lg border p-3",
                                    p.active &&
                                        "border-primary/50 bg-primary/5",
                                )}
                            >
                                <div className="flex items-center gap-2">
                                    <Terminal className="size-4 text-muted-foreground" />
                                    <span className="text-sm font-medium">
                                        {p.name}
                                    </span>
                                    {p.active ? (
                                        <span className="ml-auto rounded-full bg-primary px-2 py-0.5 text-xs font-medium text-primary-foreground">
                                            Aktif
                                        </span>
                                    ) : (
                                        <span className="ml-auto text-xs text-muted-foreground">
                                            Tidak dipakai
                                        </span>
                                    )}
                                </div>
                                <p className="flex items-center gap-1.5 truncate text-xs text-muted-foreground">
                                    {p.exists ? (
                                        <FolderCheck className="size-3.5 shrink-0 text-emerald-600" />
                                    ) : (
                                        <FolderX className="size-3.5 shrink-0 text-amber-600" />
                                    )}
                                    <span className="truncate" title={p.dir}>
                                        {p.dir}
                                    </span>
                                </p>
                                <p className="text-xs text-muted-foreground tabular-nums">
                                    {`${nf(p.tokens)} token · ${nf(p.requests)} permintaan · terakhir ${when(p.last_used_at)}`}
                                </p>
                            </li>
                        ))}
                    </ul>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Ganti profil lewat{" "}
                        <code className="rounded bg-muted px-1">
                            PROSPECTAI_CLAUDE_CLI_PROFILE
                        </code>{" "}
                        di .env, lalu{" "}
                        <code className="rounded bg-muted px-1">
                            php artisan config:clear
                        </code>
                        . Kuota langganan Claude sendiri dicek dengan{" "}
                        <code className="rounded bg-muted px-1">/usage</code> di
                        terminal Claude; angka di sini hanya panggilan dari
                        aplikasi ini.
                    </p>
                </section>

                {usage.some((u) => !activeProfiles.has(u.profile)) && (
                    <section>
                        <h3 className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Profil lain yang terpakai bulan ini
                        </h3>
                        <ul className="divide-y rounded-lg border text-xs">
                            {usage
                                .filter((u) => !activeProfiles.has(u.profile))
                                .map((u) => (
                                    <li
                                        key={u.profile}
                                        className="flex justify-between gap-3 px-3 py-2 tabular-nums"
                                    >
                                        <code>{u.profile}</code>
                                        <span className="text-muted-foreground">
                                            {`${nf(u.tokens)} token · ${nf(u.requests)} permintaan`}
                                        </span>
                                    </li>
                                ))}
                        </ul>
                    </section>
                )}
            </div>
        </Card>
    );
}

function AiCard({ settings, usage }: { settings: AiSettings; usage: AiUsage }) {
    const form = useForm({ ...settings });
    const left = usage.avg_tokens_per_request
        ? Math.floor(usage.remaining / usage.avg_tokens_per_request)
        : null;
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put("/settings/prospectai/ai", { preserveScroll: true });
    };
    const field = (
        name:
            | "five_hour_token_cap"
            | "weekly_token_cap"
            | "max_output_tokens"
            | "max_input_chars"
            | "cache_days",
        label: string,
        hint: string,
    ) => (
        <div>
            <label className="mb-1 block text-xs font-medium text-muted-foreground">
                {label}
            </label>
            <input
                className={num}
                type="number"
                min={0}
                value={form.data[name]}
                onChange={(e) => form.setData(name, Number(e.target.value))}
            />
            <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
            {form.errors[name] && (
                <p className="mt-1 text-xs text-destructive">
                    {form.errors[name]}
                </p>
            )}
        </div>
    );

    return (
        <Card title="Biaya & batas AI">
            <form onSubmit={save} className="space-y-5">
                <label
                    className={cn(
                        "flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm",
                        form.data.enabled && "border-foreground/40 bg-accent",
                    )}
                >
                    <input
                        type="checkbox"
                        className="mt-0.5 size-4"
                        checked={form.data.enabled}
                        onChange={(e) =>
                            form.setData("enabled", e.target.checked)
                        }
                    />
                    <span>
                        Aktifkan AI
                        <span className="block text-xs text-muted-foreground">
                            Mati: tidak ada permintaan yang dikirim ke AI.
                            Proposal tetap dibuat dari hasil audit tanpa biaya
                            token, dan analisis lama tetap dipakai dari cache.
                        </span>
                    </span>
                </label>

                <div className="space-y-3">
                    <AiWindowMeters windows={usage.windows} />
                    {usage.blocked_reason && (
                        <p className="text-xs text-amber-700">
                            {usage.blocked_reason}
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        {`Bulan ${usage.period}: ${nf(usage.month_tokens)} token, ${nf(usage.month_requests)} permintaan`}
                        {usage.avg_tokens_per_request
                            ? `, rata-rata ${nf(usage.avg_tokens_per_request)} token`
                            : ""}
                        {left !== null
                            ? `, cukup untuk ±${nf(left)} permintaan lagi.`
                            : "."}{" "}
                        Saat batas tercapai, AI berhenti dan alur kembali ke
                        mode tanpa AI sampai waktu reset.
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Ini batas milik aplikasi. Kuota langganan Claude
                        dihitung terpisah.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    {field(
                        "five_hour_token_cap",
                        "Batas token per 5 jam",
                        "Input + output. 0 berarti AI tidak pernah dipanggil.",
                    )}
                    {field(
                        "weekly_token_cap",
                        "Batas token per minggu",
                        "Dihitung 7 hari sejak permintaan pertama.",
                    )}
                    {field(
                        "max_output_tokens",
                        "Maks. token jawaban",
                        "Membatasi panjang jawaban per permintaan.",
                    )}
                    {field(
                        "max_input_chars",
                        "Maks. karakter konteks",
                        "Konteks dipangkas ke temuan terpenting.",
                    )}
                    {field(
                        "cache_days",
                        "Simpan cache (hari)",
                        "Input yang sama tidak dikirim ulang ke AI.",
                    )}
                </div>

                <button className={btn("primary")} disabled={form.processing}>
                    Simpan pengaturan AI
                </button>
            </form>
        </Card>
    );
}

export default function Settings({
    integrations,
    ai,
    aiRoutes,
    cliProfiles,
    profileUsage,
    company,
    extras,
}: Props) {
    return (
        <>
            <Head title="Integrasi" />
            <Page>
                <PageHeader
                    eyebrow="Pengaturan"
                    title="Integrasi"
                    description="Profil AI yang aktif, sisa pemakaian, dan status layanan luar. API key diatur di .env server dan tidak pernah ditampilkan di sini."
                />
                {/* Layar lebar: AI di kiri; perusahaan dan layanan di kanan. */}
                <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
                    <div className="flex min-w-0 flex-col gap-6">
                        <ProfilesCard
                            routes={aiRoutes}
                            cli={cliProfiles}
                            usage={profileUsage}
                            aiUsage={ai.usage}
                        />
                        <AiCard settings={ai.settings} usage={ai.usage} />
                    </div>
                    <div className="flex min-w-0 flex-col gap-6">
                        <CompanyCard company={company} />
                        <ExtrasCard extras={extras} />
                        <Card title="Layanan lain">
                            <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2">
                                {Object.entries(integrations).map(([name, active]) => {
                                    const meta = OTHER[name];

                                    return (
                                        <li
                                            key={name}
                                            className="flex items-start gap-3 rounded-lg border p-3"
                                        >
                                            <span className="mt-0.5 text-muted-foreground">
                                                {meta?.icon ?? (
                                                    <Bot className="size-4" />
                                                )}
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block text-sm font-medium">
                                                    {meta?.label ??
                                                        name.replace(/_/g, " ")}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {meta?.desc}
                                                </span>
                                            </span>
                                            <Pill ok={active}>
                                                {active ? "Aktif" : "Belum diatur"}
                                            </Pill>
                                        </li>
                                    );
                                })}
                            </ul>
                        </Card>
                    </div>
                </div>
            </Page>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [{ title: "Integrasi", href: "/settings/prospectai" }],
};
