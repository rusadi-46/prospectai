import { Head, useForm } from '@inertiajs/react';
import { CircleAlert, CircleCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { Card, Page, PageHeader, btn } from '@/components/prospectai/ui';
import { cn } from '@/lib/utils';

type AiSettings = {
    enabled: boolean;
    monthly_token_cap: number;
    max_output_tokens: number;
    max_input_chars: number;
    cache_days: number;
};
type AiUsage = {
    period: string;
    enabled: boolean;
    used_tokens: number;
    cap: number;
    remaining: number;
    requests: number;
    avg_tokens_per_request: number | null;
};
type Props = {
    integrations: Record<string, boolean>;
    defaultProvider: string;
    ai: { settings: AiSettings; usage: AiUsage };
};

const LABEL: Record<string, string> = {
    google_places: 'Google Places (pencarian bisnis)',
    claude: 'Claude (analisis AI)',
    openai: 'OpenAI-compatible',
    opencode: 'OpenCode',
    mail: 'Email SMTP (pengiriman nyata)',
};
const num =
    'h-9 w-full rounded-lg border bg-background px-3 text-sm tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const nf = (n: number) => new Intl.NumberFormat('id-ID').format(n);

function AiCard({ settings, usage }: { settings: AiSettings; usage: AiUsage }) {
    const form = useForm({ ...settings });
    const pct =
        usage.cap > 0
            ? Math.min(100, Math.round((usage.used_tokens / usage.cap) * 100))
            : 100;
    const left = usage.avg_tokens_per_request
        ? Math.floor(usage.remaining / usage.avg_tokens_per_request)
        : null;
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put('/settings/prospectai/ai', { preserveScroll: true });
    };
    const field = (
        name:
            | 'monthly_token_cap'
            | 'max_output_tokens'
            | 'max_input_chars'
            | 'cache_days',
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
        <Card title="Biaya & penggunaan AI">
            <form onSubmit={save} className="space-y-5">
                <label
                    className={cn(
                        'flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm',
                        form.data.enabled && 'border-foreground/40 bg-accent',
                    )}
                >
                    <input
                        type="checkbox"
                        className="mt-0.5 size-4"
                        checked={form.data.enabled}
                        onChange={(e) =>
                            form.setData('enabled', e.target.checked)
                        }
                    />
                    <span>
                        Aktifkan AI
                        <span className="block text-xs text-muted-foreground">
                            Mati (bawaan): tidak ada permintaan yang dikirim ke
                            penyedia AI. Proposal tetap dibuat dari hasil audit,
                            tanpa biaya token. Analisis yang pernah dibuat tetap
                            dipakai ulang dari cache.
                        </span>
                    </span>
                </label>

                <div>
                    <div className="mb-1.5 flex items-baseline justify-between text-sm">
                        <span>Token bulan {usage.period}</span>
                        <span className="text-muted-foreground tabular-nums">
                            {nf(usage.used_tokens)} / {nf(usage.cap)}
                        </span>
                    </div>
                    <div
                        className="h-2 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        aria-valuenow={usage.used_tokens}
                        aria-valuemax={usage.cap}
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
                        {usage.requests} permintaan bulan ini
                        {usage.avg_tokens_per_request
                            ? `, rata-rata ${nf(usage.avg_tokens_per_request)} token`
                            : ''}
                        {left !== null
                            ? `. Perkiraan sisa ${nf(left)} permintaan.`
                            : '.'}{' '}
                        Saat batas tercapai, AI otomatis berhenti dan alur
                        kembali ke mode gratis.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    {field(
                        'monthly_token_cap',
                        'Batas token per bulan',
                        'Input + output. 0 berarti AI tidak pernah dipanggil.',
                    )}
                    {field(
                        'max_output_tokens',
                        'Maks. token jawaban',
                        'Membatasi panjang jawaban per permintaan.',
                    )}
                    {field(
                        'max_input_chars',
                        'Maks. karakter konteks',
                        'Konteks dipangkas ke temuan terpenting.',
                    )}
                    {field(
                        'cache_days',
                        'Simpan cache (hari)',
                        'Input yang sama tidak dikirim ulang ke AI.',
                    )}
                </div>

                <button className={btn('primary')} disabled={form.processing}>
                    Simpan pengaturan AI
                </button>
                <p className="text-xs text-muted-foreground">
                    Penghitung memakai angka pemakaian yang dilaporkan penyedia
                    AI dan hanya mencakup panggilan dari aplikasi ini. Pasang
                    juga batas pengeluaran di dasbor penyedia AI Anda.
                </p>
            </form>
        </Card>
    );
}

export default function Settings({ integrations, defaultProvider, ai }: Props) {
    return (
        <>
            <Head title="Integrasi" />
            <Page className="max-w-2xl">
                <PageHeader
                    title="Integrasi"
                    description="Rahasia (API key) diatur di file .env server dan tidak pernah ditampilkan di sini."
                />
                <AiCard settings={ai.settings} usage={ai.usage} />
                <Card
                    title={`Status integrasi · provider AI default: ${defaultProvider}`}
                >
                    <ul className="divide-y">
                        {Object.entries(integrations).map(([name, active]) => (
                            <li
                                key={name}
                                className="flex items-center justify-between gap-3 py-3 text-sm"
                            >
                                <span>
                                    {LABEL[name] ?? name.replace(/_/g, ' ')}
                                </span>
                                <span
                                    className={`inline-flex items-center gap-1.5 text-xs ${active ? 'text-teal-600' : 'text-amber-600'}`}
                                >
                                    {active ? (
                                        <CircleCheck className="size-4" />
                                    ) : (
                                        <CircleAlert className="size-4" />
                                    )}
                                    {active ? 'Terkonfigurasi' : 'Belum diatur'}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>
            </Page>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [{ title: 'Integrasi', href: '/settings/prospectai' }],
};
