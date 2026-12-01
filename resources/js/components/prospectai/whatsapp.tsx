import { Link, router } from '@inertiajs/react';
import { ExternalLink, MessageCircle } from 'lucide-react';
import { useState } from 'react';
import { Select2 } from '@/components/select2';
import { btn, field } from '@/components/prospectai/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { prospectApi } from '@/lib/prospectai-api';
import { cn } from '@/lib/utils';

export type WaMode = 'manual' | 'gateway' | 'browser';

export const WA_MODE_LABEL: Record<WaMode, string> = {
    manual: 'Manual',
    gateway: 'Gateway',
    browser: 'Ekstensi browser',
};

const STATUS: Record<string, { label: string; cls: string }> = {
    queued: {
        label: 'Dalam antrean',
        cls: 'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300',
    },
    sending: {
        label: 'Sedang dikirim',
        cls: 'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300',
    },
    opened: {
        label: 'Dibuka, belum dikonfirmasi',
        cls: 'bg-amber-500/10 text-amber-800 dark:text-amber-300',
    },
    unverified: {
        label: 'Belum terverifikasi',
        cls: 'bg-amber-500/10 text-amber-800 dark:text-amber-300',
    },
    sent: {
        label: 'Terkirim',
        cls: 'bg-teal-600/10 text-teal-800 dark:text-teal-300',
    },
    failed: {
        label: 'Tidak terkirim',
        cls: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    },
    no_wa: {
        label: 'Nomor tidak valid',
        cls: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    },
    cancelled: { label: 'Dibatalkan', cls: 'bg-muted text-muted-foreground' },
};

export const waStatusLabel = (status: string) =>
    STATUS[status]?.label ?? status;

export function WaStatusBadge({ status }: { status: string }) {
    return (
        <span
            className={cn(
                'inline-flex rounded-md px-2 py-0.5 text-xs font-medium',
                STATUS[status]?.cls ?? 'bg-muted text-muted-foreground',
            )}
        >
            {waStatusLabel(status)}
        </span>
    );
}

/** Ditampilkan di lead yang nomornya terbukti tidak terdaftar di WhatsApp. */
export function WaInvalidBadge() {
    return <WaStatusBadge status="no_wa" />;
}

export function WaTabs({
    current,
}: {
    current: 'send' | 'history' | 'settings';
}) {
    const tabs = [
        { key: 'send', href: '/whatsapp', label: 'Kirim pesan' },
        { key: 'history', href: '/whatsapp/history', label: 'Riwayat' },
        { key: 'settings', href: '/whatsapp/settings', label: 'Pengaturan' },
    ];

    return (
        <nav className="flex flex-wrap gap-2" aria-label="Menu WhatsApp">
            {tabs.map((t) => (
                <Link
                    key={t.key}
                    href={t.href}
                    aria-current={t.key === current ? 'page' : undefined}
                    className={btn(t.key === current ? 'primary' : 'ghost')}
                >
                    {t.label}
                </Link>
            ))}
        </nav>
    );
}

/** Hasil kirim dikonfirmasi pengguna (mode manual) atau dikoreksi (hasil otomatis yang tidak pasti). */
export function WaConfirmButtons({
    id,
    onDone,
}: {
    id: number;
    onDone?: () => void;
}) {
    const mark = (status: string) =>
        router.patch(
            `/whatsapp/messages/${id}`,
            { status },
            { preserveScroll: true, preserveState: true, onSuccess: onDone },
        );
    const cls = 'min-h-9 rounded-md border px-2.5 text-xs hover:bg-accent';

    return (
        <span className="flex flex-wrap gap-1.5">
            <button type="button" className={cls} onClick={() => mark('sent')}>
                Terkirim
            </button>
            <button
                type="button"
                className={cls}
                onClick={() => mark('failed')}
            >
                Tidak terkirim
            </button>
            <button type="button" className={cls} onClick={() => mark('no_wa')}>
                Nomor tidak valid
            </button>
        </span>
    );
}

export type WaTarget = {
    leadId: number;
    name: string;
    phone: string;
    mode: WaMode;
    blocked: string | null;
    templates: {
        key: string;
        label: string;
        message: string;
        missing: string[];
        image: string | null;
    }[];
};

/** Lampiran template. Mode manual tidak bisa membawa gambar, jadi ditawarkan untuk diunduh. */
function WaImageNote({ src, manual }: { src: string; manual: boolean }) {
    return (
        <div className="flex items-start gap-3 rounded-lg border p-3 text-xs">
            <img
                src={src}
                alt="Lampiran gambar template"
                className="size-20 shrink-0 rounded-md object-cover"
            />
            <div className="space-y-2 text-muted-foreground">
                <p>
                    {manual
                        ? 'Mode manual tidak membawa gambar. Unduh lalu lampirkan sendiri di WhatsApp.'
                        : 'Gambar ikut terkirim dan teks menjadi keterangannya.'}
                </p>
                {manual && (
                    <a href={src} download className="inline-block underline">
                        Unduh gambar
                    </a>
                )}
            </div>
        </div>
    );
}

type SendResult = { id: number; driver: WaMode; url: string | null };

/** Kirim satu pesan: pilih template, sunting bila perlu, lalu kirim sesuai mode aktif. Pasang hanya saat dibutuhkan. */
export function WaSendDialog({
    target,
    onClose,
}: {
    target: WaTarget;
    onClose: () => void;
}) {
    const [dialogEl, setDialogEl] = useState<HTMLElement | null>(null);
    const [key, setKey] = useState(target.templates[0]?.key ?? '');
    const [text, setText] = useState(target.templates[0]?.message ?? '');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<SendResult | null>(null);

    const current = target.templates.find((t) => t.key === key);
    const missing = current?.missing ?? [];
    const image = current?.image ?? null;
    const unfilled = /\{[a-z_]+\}/.test(text);
    const manual = target.mode === 'manual';

    const choose = (next: string) => {
        setKey(next);
        setText(target.templates.find((t) => t.key === next)?.message ?? '');
    };

    const send = async () => {
        // Tab dibuka saat klik (sebelum menunggu server) agar tidak diblokir pemblokir pop-up.
        const tab = manual ? window.open('', '_blank') : null;
        if (tab) tab.opener = null;
        setBusy(true);
        setError(null);
        try {
            const res = await prospectApi<SendResult>(
                '/whatsapp/messages',
                'POST',
                {
                    lead_id: target.leadId,
                    template_key: key,
                    message: text,
                },
            );
            if (res.url && tab) tab.location.href = res.url;
            else tab?.close();
            setResult(res);
            router.reload();
        } catch (e) {
            tab?.close();
            setError(e instanceof Error ? e.message : 'Pesan gagal dikirim.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                ref={setDialogEl}
                className="max-h-[90vh] overflow-y-auto sm:max-w-xl"
            >
                <DialogHeader>
                    <DialogTitle>Kirim WhatsApp</DialogTitle>
                    <DialogDescription
                        data-no-i18n
                    >{`${target.name} · +${target.phone}`}</DialogDescription>
                </DialogHeader>

                {result ? (
                    <div className="space-y-3 text-sm">
                        {result.driver === 'manual' ? (
                            <>
                                <p>
                                    Tekan kirim di WhatsApp, lalu catat hasilnya
                                    di sini.
                                </p>
                                {result.url && (
                                    <a
                                        href={result.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className={btn('ghost')}
                                    >
                                        <ExternalLink className="size-4" /> Buka
                                        WhatsApp lagi
                                    </a>
                                )}
                                {image && <WaImageNote src={image} manual />}
                                <WaConfirmButtons
                                    id={result.id}
                                    onDone={onClose}
                                />
                            </>
                        ) : (
                            <p>
                                Pesan masuk antrean. Pantau hasilnya di tab
                                Riwayat.
                            </p>
                        )}
                        <div className="flex justify-end">
                            <button
                                type="button"
                                className={btn('ghost')}
                                onClick={onClose}
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                ) : target.blocked ? (
                    <div className="space-y-3 text-sm">
                        <p className="rounded-lg bg-amber-500/10 px-3 py-2">
                            {target.blocked}
                        </p>
                        <p className="text-muted-foreground">
                            Lihat detail pesan sebelumnya di{' '}
                            <Link
                                href="/whatsapp/history"
                                className="underline"
                            >
                                riwayat WhatsApp
                            </Link>
                            .
                        </p>
                    </div>
                ) : (
                    <div className="space-y-3">
                        {target.templates.length > 1 && (
                            <Select2
                                aria-label="Template pesan"
                                value={key}
                                onChange={choose}
                                searchable={false}
                                dropdownParent={dialogEl}
                                options={target.templates.map((t) => ({
                                    value: t.key,
                                    label: t.label,
                                }))}
                            />
                        )}
                        <textarea
                            aria-label="Isi pesan"
                            className={cn(field, 'h-56 py-2 leading-relaxed')}
                            value={text}
                            maxLength={2000}
                            onChange={(e) => setText(e.target.value)}
                        />
                        {image && <WaImageNote src={image} manual={manual} />}
                        {unfilled && (
                            <p className="text-xs text-amber-700 dark:text-amber-300">
                                {missing.length > 0
                                    ? `Data belum ada: ${missing.join(', ')}. Ganti bagian dalam kurung kurawal sebelum mengirim.`
                                    : 'Ganti bagian dalam kurung kurawal sebelum mengirim.'}
                            </p>
                        )}
                        {error && (
                            <p
                                role="alert"
                                className="text-xs text-destructive"
                            >
                                {error}
                            </p>
                        )}
                        <div className="flex justify-end gap-2">
                            <button
                                type="button"
                                className={btn('ghost')}
                                onClick={onClose}
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                className={btn('primary')}
                                disabled={busy || unfilled || !text.trim()}
                                onClick={send}
                            >
                                <MessageCircle className="size-4" />
                                {manual ? 'Buka WhatsApp' : 'Masukkan antrean'}
                            </button>
                        </div>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
