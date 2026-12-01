import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/prospectai/confirm-dialog';
import {
    Card,
    EmptyState,
    Page,
    PageHeader,
    btn,
    field,
} from '@/components/prospectai/ui';
import {
    WA_MODE_LABEL,
    WaConfirmButtons,
    WaStatusBadge,
    WaTabs,
    waStatusLabel,
} from '@/components/prospectai/whatsapp';
import type { WaMode } from '@/components/prospectai/whatsapp';
import { cn } from '@/lib/utils';

type Message = {
    id: number;
    phone: string;
    message: string;
    image: string | null;
    driver: WaMode;
    status: string;
    error: string | null;
    created_at: string;
    scheduled_at: string | null;
    lead: {
        id: number;
        business_name: string;
        deleted_at: string | null;
    } | null;
};
type Props = {
    messages: {
        data: Message[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    status: string | null;
    counts: Record<string, number>;
    suppressions: { id: number; phone: string; created_at: string }[];
    mode: WaMode;
};

const FILTERS = [
    'queued',
    'opened',
    'unverified',
    'sent',
    'failed',
    'no_wa',
    'cancelled',
];
const fmtDate = (d: string) =>
    new Date(d).toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

export default function History({
    messages,
    status,
    counts,
    suppressions,
    mode,
}: Props) {
    const [cancelOpen, setCancelOpen] = useState(false);
    const block = useForm({ phone: '' });
    const submitBlock = (e: FormEvent) => {
        e.preventDefault();
        block.post('/whatsapp/suppressions', {
            preserveScroll: true,
            onSuccess: () => block.reset(),
        });
    };

    return (
        <>
            <Head title="Riwayat WhatsApp" />
            <Page>
                <PageHeader
                    eyebrow="Follow-up"
                    title="Riwayat WhatsApp"
                    description="Semua pesan, hasil pengirimannya, dan nomor yang tidak boleh dihubungi."
                    actions={<WaTabs current="history" />}
                />

                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href="/whatsapp/history"
                        className={btn(status === null ? 'primary' : 'ghost')}
                    >
                        Semua
                    </Link>
                    {FILTERS.map((f) => (
                        <Link
                            key={f}
                            href={`/whatsapp/history?status=${f}`}
                            className={btn(status === f ? 'primary' : 'ghost')}
                        >
                            <span>{waStatusLabel(f)}</span>
                            <span className="tabular-nums opacity-70">
                                {counts[f] ?? 0}
                            </span>
                        </Link>
                    ))}
                    {(counts.queued ?? 0) > 0 && (
                        <button
                            className={btn('danger')}
                            onClick={() => setCancelOpen(true)}
                        >
                            Batalkan antrean
                        </button>
                    )}
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div className="space-y-4 lg:col-span-2">
                        {messages.data.length === 0 ? (
                            <EmptyState
                                title="Belum ada pesan"
                                description="Pesan yang Anda kirim dari tab Kirim pesan muncul di sini."
                            />
                        ) : (
                            <Card className="[&>div]:p-0">
                                <ul className="divide-y">
                                    {messages.data.map((m) => (
                                        <li
                                            key={m.id}
                                            className="space-y-2 px-5 py-4 text-sm"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    {m.lead &&
                                                    !m.lead.deleted_at ? (
                                                        <Link
                                                            href={`/leads/${m.lead.id}`}
                                                            className="font-medium hover:underline"
                                                            data-no-i18n
                                                        >
                                                            {
                                                                m.lead
                                                                    .business_name
                                                            }
                                                        </Link>
                                                    ) : (
                                                        <span className="font-medium">
                                                            {m.lead
                                                                ?.business_name ??
                                                                'Pesan uji'}
                                                        </span>
                                                    )}
                                                    <p className="text-xs text-muted-foreground">
                                                        {`+${m.phone} · ${fmtDate(m.created_at)}`}
                                                        {' · '}
                                                        <span>
                                                            {
                                                                WA_MODE_LABEL[
                                                                    m.driver
                                                                ]
                                                            }
                                                        </span>
                                                    </p>
                                                </div>
                                                <WaStatusBadge
                                                    status={m.status}
                                                />
                                            </div>
                                            {m.status === 'queued' &&
                                                m.scheduled_at && (
                                                    <p className="text-xs text-muted-foreground">{`Dijadwalkan ${fmtDate(m.scheduled_at)}`}</p>
                                                )}
                                            {m.error && (
                                                <p className="text-xs break-words text-destructive">
                                                    {m.error}
                                                </p>
                                            )}
                                            {m.image && (
                                                <a
                                                    href={m.image}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="inline-block text-xs underline"
                                                >
                                                    Lihat gambar lampiran
                                                </a>
                                            )}
                                            <details className="text-xs">
                                                <summary className="cursor-pointer text-muted-foreground">
                                                    Lihat pesan
                                                </summary>
                                                <p
                                                    className="mt-2 rounded-lg bg-muted/50 p-3 break-words whitespace-pre-wrap"
                                                    data-no-i18n
                                                >
                                                    {m.message}
                                                </p>
                                            </details>
                                            <div className="flex flex-wrap items-center gap-2">
                                                {[
                                                    'opened',
                                                    'unverified',
                                                    'failed',
                                                ].includes(m.status) && (
                                                    <WaConfirmButtons
                                                        id={m.id}
                                                    />
                                                )}
                                                {[
                                                    'failed',
                                                    'unverified',
                                                ].includes(m.status) &&
                                                    mode !== 'manual' && (
                                                        <button
                                                            className="min-h-9 rounded-md border px-2.5 text-xs hover:bg-accent"
                                                            title="Periksa dulu di WhatsApp agar pesan tidak terkirim ganda."
                                                            onClick={() =>
                                                                router.post(
                                                                    `/whatsapp/messages/${m.id}/retry`,
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            Kirim ulang
                                                        </button>
                                                    )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        )}
                        <nav
                            className="flex flex-wrap justify-center gap-1"
                            aria-label="Halaman"
                        >
                            {messages.links.map((l, i) =>
                                l.url ? (
                                    <Link
                                        key={i}
                                        href={l.url}
                                        preserveScroll
                                        className={`rounded-md px-3 py-1.5 text-sm ${l.active ? 'bg-primary text-primary-foreground' : 'hover:bg-accent'}`}
                                        dangerouslySetInnerHTML={{
                                            __html: l.label,
                                        }}
                                    />
                                ) : (
                                    <span
                                        key={i}
                                        className="px-3 py-1.5 text-sm text-muted-foreground/50"
                                        dangerouslySetInnerHTML={{
                                            __html: l.label,
                                        }}
                                    />
                                ),
                            )}
                        </nav>
                    </div>

                    <div>
                        <Card title="Jangan hubungi">
                            <p className="text-sm text-muted-foreground">
                                Tambahkan nomor yang membalas STOP atau meminta
                                tidak dihubungi. Balasan tidak terbaca otomatis.
                            </p>
                            <form
                                onSubmit={submitBlock}
                                className="mt-3 flex gap-2"
                            >
                                <input
                                    className={cn(field, 'min-w-0')}
                                    inputMode="tel"
                                    placeholder="0812…"
                                    aria-label="Nomor WhatsApp"
                                    value={block.data.phone}
                                    onChange={(e) =>
                                        block.setData('phone', e.target.value)
                                    }
                                    required
                                />
                                <button
                                    className={
                                        btn('ghost') +
                                        ' shrink-0 whitespace-nowrap'
                                    }
                                    disabled={block.processing}
                                >
                                    Blokir
                                </button>
                            </form>
                            <ul className="mt-3 divide-y text-sm">
                                {suppressions.map((s) => (
                                    <li
                                        key={s.id}
                                        className="flex items-center justify-between gap-2 py-2"
                                    >
                                        <span className="tabular-nums">{`+${s.phone}`}</span>
                                        <button
                                            className="text-xs underline"
                                            onClick={() =>
                                                router.delete(
                                                    `/whatsapp/suppressions/${s.id}`,
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Buka blokir
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </div>
                </div>

                <ConfirmDialog
                    open={cancelOpen}
                    onOpenChange={setCancelOpen}
                    title="Batalkan semua pesan di antrean?"
                    description="Pesan yang sedang dikirim tidak ikut dibatalkan."
                    confirmLabel="Batalkan antrean"
                    onConfirm={() =>
                        router.delete('/whatsapp/queue', {
                            onFinish: () => setCancelOpen(false),
                        })
                    }
                />
            </Page>
        </>
    );
}

History.layout = {
    breadcrumbs: [
        { title: 'WhatsApp', href: '/whatsapp' },
        { title: 'Riwayat', href: '/whatsapp/history' },
    ],
};
