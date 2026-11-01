import { Head, router, useForm } from '@inertiajs/react';
import { CircleAlert, Globe, Search, Sparkles } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    Card,
    Page,
    PageHeader,
    ScoreBadge,
    btn,
    field,
} from '@/components/prospectai/ui';
import { cn } from '@/lib/utils';

type Mode = 'places' | 'crawl' | 'both';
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
    storage: 'safe' | 'full';
};
type AutoSettings = {
    auto_enabled: boolean;
    per_run: number;
    per_day: number;
    min_score: number;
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
type Props = {
    configured: boolean;
    usage: Usage;
    settings: Settings;
    retentionDays: number;
    countries: Record<string, string>;
    defaultCountry: string;
    auto: Auto;
};

const EXAMPLES = [
    'klinik gigi di Bandung',
    'restoran di Surabaya',
    'toko furniture Jakarta Selatan',
    'bengkel mobil di Medan',
];
const MODES: { value: Mode; title: string; desc: string; icon: ReactNode }[] = [
    {
        value: 'places',
        title: 'Google Places',
        desc: 'Cari bisnis di Google. Memakai kuota API.',
        icon: <Search className="size-4" />,
    },
    {
        value: 'crawl',
        title: 'Crawl website',
        desc: 'Tempel daftar URL. Tanpa Google, tanpa biaya API.',
        icon: <Globe className="size-4" />,
    },
    {
        value: 'both',
        title: 'Keduanya',
        desc: 'Cari di Google, lalu audit otomatis website yang ditemukan.',
        icon: <Sparkles className="size-4" />,
    },
];

function UsagePanel({ usage, settings }: { usage: Usage; settings: Settings }) {
    const form = useForm({ ...settings });
    const pct =
        usage.limit > 0
            ? Math.min(100, Math.round((usage.used / usage.limit) * 100))
            : 100;
    const warn = pct >= 80;
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put('/discovery/settings', { preserveScroll: true });
    };
    const num =
        'h-9 w-full rounded-lg border bg-background px-3 text-sm tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

    return (
        <Card title="Batas & biaya Google Places">
            <div className="space-y-4">
                <div>
                    <div className="mb-1.5 flex items-baseline justify-between text-sm">
                        <span>Bulan {usage.period}</span>
                        <span className="text-muted-foreground tabular-nums">
                            {usage.used} / {usage.limit} permintaan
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
                                'h-full rounded-full',
                                warn ? 'bg-amber-500' : 'bg-primary/70',
                            )}
                            style={{ width: `${pct}%` }}
                        />
                    </div>
                    <p className="mt-1.5 text-xs text-muted-foreground">
                        Sisa {usage.remaining}. Estimasi biaya bulan ini $
                        {usage.estimated_cost_usd.toFixed(2)}; biaya maksimum
                        yang mungkin dengan pengaturan ini $
                        {usage.max_possible_cost_usd.toFixed(2)}.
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
                                    'allow_over_free',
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
                                        'max_extra_spend_usd',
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
                                        'safe',
                                        'Aman (disarankan)',
                                        'Telepon, alamat, rating, dan tautan Maps dihapus otomatis setelah masa simpan.',
                                    ],
                                    [
                                        'full',
                                        'Penuh',
                                        'Semua disimpan tanpa batas waktu. Pilih hanya jika Anda sudah memastikan ketentuan Google mengizinkan.',
                                    ],
                                ] as const
                            ).map(([v, t, d]) => (
                                <label
                                    key={v}
                                    className={cn(
                                        'flex cursor-pointer items-start gap-2.5 rounded-lg border p-2.5 text-sm',
                                        form.data.storage === v &&
                                            'border-foreground/40 bg-accent',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="storage"
                                        className="mt-0.5"
                                        checked={form.data.storage === v}
                                        onChange={() =>
                                            form.setData('storage', v)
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
                                            'free_quota',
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
                                            'price_per_1000',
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
                                <select
                                    className={field}
                                    value={form.data.max_pages}
                                    onChange={(e) =>
                                        form.setData(
                                            'max_pages',
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {[1, 2, 3].map((n) => (
                                        <option key={n} value={n}>
                                            {n} halaman (hingga {n * 20} bisnis)
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Isi sesuai daftar harga Google yang berlaku untuk
                            akun Anda; angka bawaan bisa berbeda.
                        </p>
                    </details>

                    <button
                        className={btn('ghost') + ' w-full'}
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
        form.put('/discovery/auto-crawl/settings', { preserveScroll: true });
    };
    const num =
        'h-9 w-full rounded-lg border bg-background px-3 text-sm tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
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
                Sistem memilih sendiri website yang belum diaudit,{' '}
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
                        {auto.used_today} / {auto.settings.per_day} audit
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
                            'h-full rounded-full',
                            pct >= 80 ? 'bg-amber-500' : 'bg-primary/70',
                        )}
                        style={{ width: `${pct}%` }}
                    />
                </div>
                <p className="mt-1.5 text-xs text-muted-foreground">
                    {auto.eligible} website menunggu. Jalan berikutnya:{' '}
                    {auto.next_batch} teratas.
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
                                        '',
                                    )}
                                    {l.city ? ` · ${l.city}` : ''}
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
                className={btn('primary') + ' w-full sm:w-auto'}
                disabled={auto.next_batch < 1}
                onClick={() =>
                    router.post(
                        '/discovery/auto-crawl/run',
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
                            form.setData('auto_enabled', e.target.checked)
                        }
                    />
                    <span>
                        Jalankan otomatis tiap jam
                        <span className="block text-xs text-muted-foreground">
                            Mati (bawaan): hanya jalan saat Anda menekan tombol.
                            Butuh{' '}
                            <code className="rounded bg-muted px-1">
                                schedule:work
                            </code>{' '}
                            atau cron di server.
                        </span>
                    </span>
                </label>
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
                                form.setData('per_run', Number(e.target.value))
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
                                form.setData('per_day', Number(e.target.value))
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
                                    'min_score',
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
                <button className={btn('ghost')} disabled={form.processing}>
                    Simpan pengaturan audit
                </button>
            </form>
        </div>
    );
}

export default function Discovery({
    configured,
    usage,
    settings,
    retentionDays,
    countries,
    defaultCountry,
    auto,
}: Props) {
    const form = useForm<{
        mode: Mode;
        query: string;
        limit: number;
        urls: string;
        country_code: string;
        city: string;
    }>({
        mode: 'places',
        query: '',
        limit: 20,
        urls: '',
        country_code: defaultCountry,
        city: '',
    });
    const [crawlSource, setCrawlSource] = useState<'manual' | 'auto'>('manual');
    const usesGoogle = form.data.mode !== 'crawl';
    const needed = Math.ceil(form.data.limit / 20);
    const blocked = usesGoogle && (!configured || usage.remaining < 1);
    const limits = [20, 40, 60].filter((n) => n <= settings.max_pages * 20);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/discovery/search', { preserveScroll: true });
    };

    return (
        <>
            <Head title="Discover" />
            <Page>
                <PageHeader
                    title="Cari bisnis"
                    description="Pilih sumbernya. Setiap hasil disimpan sebagai lead dan langsung diberi skor kecocokan."
                />

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Card>
                            <form onSubmit={submit} className="space-y-5">
                                <fieldset>
                                    <legend className="mb-2 text-sm font-medium">
                                        Sumber
                                    </legend>
                                    <div
                                        className="grid gap-2 sm:grid-cols-3"
                                        role="radiogroup"
                                    >
                                        {MODES.map((m) => (
                                            <label
                                                key={m.value}
                                                className={cn(
                                                    'flex cursor-pointer flex-col gap-1 rounded-lg border p-3 text-sm transition-colors hover:bg-accent/50',
                                                    form.data.mode ===
                                                        m.value &&
                                                        'border-foreground/50 bg-accent',
                                                )}
                                            >
                                                <input
                                                    type="radio"
                                                    name="mode"
                                                    value={m.value}
                                                    className="sr-only"
                                                    checked={
                                                        form.data.mode ===
                                                        m.value
                                                    }
                                                    onChange={() =>
                                                        form.setData(
                                                            'mode',
                                                            m.value,
                                                        )
                                                    }
                                                />
                                                <span className="flex items-center gap-2 font-medium">
                                                    {m.icon}
                                                    {m.title}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {m.desc}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>

                                {usesGoogle && !configured && (
                                    <div className="flex gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm">
                                        <CircleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                        <p>
                                            Google Places API key belum diisi (
                                            <code className="rounded bg-muted px-1">
                                                PROSPECTAI_GOOGLE_PLACES_KEY
                                            </code>
                                            ). Pilih “Crawl website” untuk
                                            memakai tanpa Google.
                                        </p>
                                    </div>
                                )}
                                {usesGoogle &&
                                    configured &&
                                    usage.remaining < 1 && (
                                        <div className="flex gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm">
                                            <CircleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                            <p>
                                                Batas pemakaian Google Places
                                                bulan ini tercapai. Gunakan
                                                “Crawl website”, atau ubah batas
                                                di panel samping.
                                            </p>
                                        </div>
                                    )}

                                {usesGoogle && (
                                    <div className="space-y-4">
                                        <div>
                                            <label
                                                htmlFor="q"
                                                className="mb-1.5 block text-sm font-medium"
                                            >
                                                Kategori + lokasi
                                            </label>
                                            <input
                                                id="q"
                                                className={field}
                                                placeholder="mis. klinik gigi di Bandung"
                                                value={form.data.query}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'query',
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
                                                                'query',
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
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <label
                                                    htmlFor="country"
                                                    className="mb-1.5 block text-sm font-medium"
                                                >
                                                    Negara
                                                </label>
                                                <select
                                                    id="country"
                                                    className={field}
                                                    value={
                                                        form.data.country_code
                                                    }
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'country_code',
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Semua negara
                                                    </option>
                                                    {Object.entries(
                                                        countries,
                                                    ).map(([code, name]) => (
                                                        <option
                                                            key={code}
                                                            value={code}
                                                        >
                                                            {name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div>
                                                <label
                                                    htmlFor="city"
                                                    className="mb-1.5 block text-sm font-medium"
                                                >
                                                    Kota / kabupaten (opsional)
                                                </label>
                                                <input
                                                    id="city"
                                                    className={field}
                                                    placeholder="mis. Bandung"
                                                    value={form.data.city}
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'city',
                                                            e.target.value,
                                                        )
                                                    }
                                                    maxLength={80}
                                                />
                                            </div>
                                            <p className="text-xs text-muted-foreground sm:col-span-2">
                                                Hasil di luar negara/kota ini
                                                dibuang. Google hanya
                                                menjadikannya kecenderungan,
                                                jadi pembuangan dilakukan
                                                setelah hasil diterima dan tetap
                                                memakai kuota.
                                            </p>
                                        </div>
                                        <div className="sm:max-w-xs">
                                            <label
                                                htmlFor="limit"
                                                className="mb-1.5 block text-sm font-medium"
                                            >
                                                Jumlah hasil
                                            </label>
                                            <select
                                                id="limit"
                                                className={field}
                                                value={form.data.limit}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'limit',
                                                        Number(e.target.value),
                                                    )
                                                }
                                            >
                                                {limits.map((n) => (
                                                    <option key={n} value={n}>
                                                        {n} bisnis
                                                    </option>
                                                ))}
                                            </select>
                                            <p className="mt-1.5 text-xs text-muted-foreground">
                                                Memakai sampai {needed}{' '}
                                                permintaan API (sisa{' '}
                                                {usage.remaining}).
                                            </p>
                                        </div>
                                    </div>
                                )}

                                {form.data.mode === 'crawl' && (
                                    <div className="space-y-4">
                                        <div
                                            className="inline-flex rounded-lg border p-0.5 text-sm"
                                            role="tablist"
                                            aria-label="Cara memilih website"
                                        >
                                            {(
                                                [
                                                    ['manual', 'Manual'],
                                                    [
                                                        'auto',
                                                        'Otomatis (potensi tertinggi dulu)',
                                                    ],
                                                ] as const
                                            ).map(([v, label]) => (
                                                <button
                                                    type="button"
                                                    role="tab"
                                                    aria-selected={
                                                        crawlSource === v
                                                    }
                                                    key={v}
                                                    onClick={() =>
                                                        setCrawlSource(v)
                                                    }
                                                    className={cn(
                                                        'rounded-md px-3 py-1.5',
                                                        crawlSource === v
                                                            ? 'bg-primary text-primary-foreground'
                                                            : 'text-muted-foreground hover:text-foreground',
                                                    )}
                                                >
                                                    {label}
                                                </button>
                                            ))}
                                        </div>
                                        {crawlSource === 'auto' ? (
                                            <AutoPanel auto={auto} />
                                        ) : (
                                            <div>
                                                <label
                                                    htmlFor="urls"
                                                    className="mb-1.5 block text-sm font-medium"
                                                >
                                                    Daftar website (satu per
                                                    baris, maks. 50)
                                                </label>
                                                <textarea
                                                    id="urls"
                                                    rows={7}
                                                    className="w-full rounded-lg border bg-background px-3 py-2 font-mono text-sm placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                    placeholder={
                                                        'https://tokomaju.co.id\nKlinik Senyum, klinik-senyum.com\nBengkel Jaya | https://bengkeljaya.id'
                                                    }
                                                    value={form.data.urls}
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'urls',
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
                                                    Format bebas: URL saja, atau
                                                    “Nama, URL”. Website diaudit
                                                    bertahap lewat queue (1 per
                                                    20 detik). Hanya audit situs
                                                    yang boleh Anda periksa.
                                                </p>
                                            </div>
                                        )}
                                    </div>
                                )}

                                {form.data.mode === 'both' && (
                                    <p className="text-xs text-muted-foreground">
                                        Website dari hasil Google dijadwalkan
                                        untuk audit otomatis.
                                    </p>
                                )}

                                {!(
                                    form.data.mode === 'crawl' &&
                                    crawlSource === 'auto'
                                ) && (
                                    <button
                                        className={
                                            btn('primary') + ' w-full sm:w-auto'
                                        }
                                        disabled={form.processing || blocked}
                                    >
                                        <Search className="size-4" />{' '}
                                        {form.processing
                                            ? 'Memproses…'
                                            : form.data.mode === 'crawl'
                                              ? 'Simpan & audit'
                                              : 'Cari & simpan'}
                                    </button>
                                )}
                            </form>
                        </Card>

                        <Card title="Catatan">
                            <ul className="list-disc space-y-1.5 pl-4 text-sm text-muted-foreground">
                                <li>
                                    Bisnis dengan banyak ulasan tetapi tanpa
                                    website atau dengan website lemah biasanya
                                    prospek terbaik.
                                </li>
                                <li>
                                    Mode Google memakai Places API resmi;
                                    aplikasi ini tidak mengambil data dari
                                    halaman Google Maps.
                                </li>
                                <li>
                                    Mode aman menghapus telepon, alamat, rating,
                                    dan tautan Maps hasil Google setelah{' '}
                                    {retentionDays} hari. Nama, website, dan
                                    hasil audit tetap disimpan. Ini mengurangi,
                                    bukan menghilangkan, risiko terhadap
                                    ketentuan Google.
                                </li>
                            </ul>
                        </Card>
                    </div>

                    <div className="lg:col-span-1">
                        <UsagePanel usage={usage} settings={settings} />
                    </div>
                </div>
            </Page>
        </>
    );
}

Discovery.layout = { breadcrumbs: [{ title: 'Discover', href: '/discovery' }] };
