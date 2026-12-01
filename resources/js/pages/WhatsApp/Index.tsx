import { Head, Link, router } from '@inertiajs/react';
import { Ban, ImagePlus, MessageCircle, Send } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/prospectai/confirm-dialog';
import {
    Card,
    EmptyState,
    Page,
    PageHeader,
    ScoreBadge,
    btn,
    field,
} from '@/components/prospectai/ui';
import {
    WA_MODE_LABEL,
    WaConfirmButtons,
    WaSendDialog,
    WaStatusBadge,
    WaTabs,
} from '@/components/prospectai/whatsapp';
import type { WaMode, WaTarget } from '@/components/prospectai/whatsapp';
import { Select2 } from '@/components/select2';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

type Row = {
    lead_id: number;
    name: string;
    city: string | null;
    score: number;
    band: string;
    phone: string;
    source: 'inbound' | 'website' | 'phone';
    message: string | null;
    blocked: string | null;
    last: {
        id: number;
        status: string;
        error: string | null;
        updated_at: string;
    } | null;
};
type Template = {
    key: string;
    label: string;
    text: string;
    custom: boolean;
    image: string | null;
};
type Filters = {
    template_key: string;
    text: string;
    search: string;
    band: string;
};
type Props = {
    rows: Row[];
    templates: Template[];
    placeholders: Record<string, string>;
    filters: Filters;
    mode: WaMode;
    bulkLimit: number;
    cooldownDays: number;
    imageReady: boolean;
};

const SOURCE = {
    inbound: 'dari form audit',
    website: 'dari website',
    phone: 'dari telepon',
};

export default function Index({
    rows,
    templates,
    placeholders,
    filters,
    mode,
    bulkLimit,
    cooldownDays,
    imageReady,
}: Props) {
    const [text, setText] = useState(filters.text);
    const [search, setSearch] = useState(filters.search);
    const [selected, setSelected] = useState<number[]>([]);
    const [target, setTarget] = useState<WaTarget | null>(null);
    const [confirmBulk, setConfirmBulk] = useState(false);
    const [sending, setSending] = useState(false);
    const [suppressing, setSuppressing] = useState<Row | null>(null);
    const [uploading, setUploading] = useState(false);

    const template =
        templates.find((t) => t.key === filters.template_key) ?? templates[0];
    const ready = rows.filter((r) => r.blocked === null);
    const chosen = ready
        .filter((r) => selected.includes(r.lead_id))
        .slice(0, bulkLimit);
    const selectable = ready.slice(0, bulkLimit).map((r) => r.lead_id);
    const allChosen =
        selectable.length > 0 && chosen.length === selectable.length;
    // Pratinjau harus sesuai dengan teks yang dikirim.
    const stale = text.trim() !== filters.text.trim();
    const bulk = mode !== 'manual';
    const imageBlocked = bulk && template.image !== null && !imageReady;

    // Ganti template memakai teks tersimpan; teks di editor hanya dibawa lewat "Perbarui pratinjau".
    const load = (next: Partial<Filters>) => {
        const query = {
            template_key: filters.template_key,
            search,
            band: filters.band,
            ...next,
        };
        router.get(
            '/whatsapp',
            Object.fromEntries(
                Object.entries(query).filter(([, v]) => v),
            ) as Record<string, string>,
        );
    };
    const submitSearch = (e: FormEvent) => {
        e.preventDefault();
        load({ text: filters.text });
    };
    const toggle = (id: number) =>
        setSelected((s) =>
            s.includes(id) ? s.filter((x) => x !== id) : [...s, id],
        );

    const open = (row: Row) =>
        setTarget({
            leadId: row.lead_id,
            name: row.name,
            phone: row.phone,
            mode,
            blocked: null,
            templates: [
                {
                    key: template.key,
                    label: template.label,
                    message: row.message ?? '',
                    missing: [],
                    image: template.image,
                },
            ],
        });

    // preserveState menjaga teks yang sedang disunting saat gambar diganti.
    const imageUrl = `/whatsapp/templates/${filters.template_key}/image`;
    const uploadImage = (file: File) =>
        router.post(
            imageUrl,
            { image: file },
            {
                forceFormData: true,
                preserveState: true,
                preserveScroll: true,
                onStart: () => setUploading(true),
                onFinish: () => setUploading(false),
            },
        );

    const sendBulk = () =>
        router.post(
            '/whatsapp/bulk',
            {
                template_key: filters.template_key,
                text: filters.text,
                lead_ids: chosen.map((r) => r.lead_id),
            },
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onSuccess: () => setSelected([]),
                onFinish: () => {
                    setSending(false);
                    setConfirmBulk(false);
                },
            },
        );

    return (
        <>
            <Head title="WhatsApp" />
            <Page>
                <PageHeader
                    eyebrow="Follow-up"
                    title="WhatsApp"
                    description="Sapa calon klien dengan pesan yang ramah, satu per satu atau sekaligus."
                    actions={<WaTabs current="send" />}
                />

                <p className="text-sm text-muted-foreground">
                    {`Mode aktif: ${WA_MODE_LABEL[mode]}. Nomor yang sama tidak dikirimi lagi selama ${cooldownDays} hari.`}
                </p>

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-5">
                    <div className="space-y-6 xl:col-span-2">
                        <Card title="Template pesan">
                            <div className="space-y-3">
                                <Select2
                                    aria-label="Template pesan"
                                    value={filters.template_key}
                                    onChange={(v) =>
                                        v &&
                                        v !== filters.template_key &&
                                        load({ template_key: v })
                                    }
                                    searchable={false}
                                    options={templates.map((t) => ({
                                        value: t.key,
                                        label: t.label,
                                    }))}
                                />
                                <textarea
                                    aria-label="Teks template"
                                    className={cn(
                                        field,
                                        'h-72 py-2 leading-relaxed',
                                    )}
                                    value={text}
                                    maxLength={1000}
                                    onChange={(e) => setText(e.target.value)}
                                />
                                <div className="flex flex-wrap gap-2">
                                    <button
                                        className={btn(
                                            stale ? 'primary' : 'ghost',
                                        )}
                                        disabled={!stale}
                                        onClick={() => load({ text })}
                                    >
                                        Perbarui pratinjau
                                    </button>
                                    <button
                                        className={btn('ghost')}
                                        onClick={() =>
                                            router.put(
                                                `/whatsapp/templates/${filters.template_key}`,
                                                { text },
                                                { preserveState: false },
                                            )
                                        }
                                    >
                                        Simpan template
                                    </button>
                                    {template.custom && (
                                        <button
                                            className={btn('ghost')}
                                            onClick={() =>
                                                router.delete(
                                                    `/whatsapp/templates/${filters.template_key}`,
                                                    { preserveState: false },
                                                )
                                            }
                                        >
                                            Kembalikan bawaan
                                        </button>
                                    )}
                                </div>
                                <div className="space-y-2 border-t pt-3">
                                    <h3 className="text-sm font-medium">
                                        Lampiran gambar
                                    </h3>
                                    {template.image && (
                                        <img
                                            src={template.image}
                                            alt="Lampiran gambar template"
                                            className="max-h-56 w-auto max-w-full rounded-lg border"
                                        />
                                    )}
                                    <div className="flex flex-wrap gap-2">
                                        <label
                                            className={cn(
                                                btn('ghost'),
                                                'cursor-pointer focus-within:ring-2 focus-within:ring-ring',
                                            )}
                                        >
                                            <ImagePlus className="size-4" />
                                            <span>
                                                {uploading
                                                    ? 'Mengunggah…'
                                                    : template.image
                                                      ? 'Ganti gambar'
                                                      : 'Pilih gambar'}
                                            </span>
                                            <input
                                                type="file"
                                                className="sr-only"
                                                accept="image/jpeg,image/png,image/webp"
                                                disabled={uploading}
                                                onChange={(e) => {
                                                    const file =
                                                        e.target.files?.[0];
                                                    // Dikosongkan agar berkas yang sama bisa dipilih lagi.
                                                    e.target.value = '';
                                                    if (file) uploadImage(file);
                                                }}
                                            />
                                        </label>
                                        {template.image && (
                                            <button
                                                className={btn('danger')}
                                                onClick={() =>
                                                    router.delete(imageUrl, {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                    })
                                                }
                                            >
                                                Hapus gambar
                                            </button>
                                        )}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        JPG, PNG, atau WebP, maksimal 2 MB.
                                        Berlaku untuk template ini.
                                    </p>
                                    {template.image && mode === 'manual' && (
                                        <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-xs">
                                            Mode manual tidak membawa gambar.
                                            Unduh lalu lampirkan sendiri di
                                            WhatsApp.
                                        </p>
                                    )}
                                </div>
                                <dl className="space-y-1 text-xs text-muted-foreground">
                                    {Object.entries(placeholders).map(
                                        ([name, label]) => (
                                            <div
                                                key={name}
                                                className="flex gap-2"
                                            >
                                                <dt>
                                                    <code>{`{${name}}`}</code>
                                                </dt>
                                                <dd>{label}</dd>
                                            </div>
                                        ),
                                    )}
                                </dl>
                            </div>
                        </Card>
                    </div>

                    <div className="space-y-4 xl:col-span-3">
                        <form
                            onSubmit={submitSearch}
                            className="grid gap-2 sm:flex sm:flex-wrap"
                        >
                            <input
                                className={cn(field, 'sm:max-w-xs')}
                                placeholder="Cari nama bisnis…"
                                aria-label="Cari lead"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                            <div className="min-w-[11rem]">
                                <Select2
                                    aria-label="Semua skor"
                                    placeholder="Semua skor"
                                    clearable
                                    value={filters.band}
                                    onChange={(v) =>
                                        v !== filters.band &&
                                        load({ band: v, text: filters.text })
                                    }
                                    options={[
                                        {
                                            value: 'high',
                                            label: 'Prioritas tinggi',
                                        },
                                        {
                                            value: 'medium',
                                            label: 'Menjanjikan',
                                        },
                                        { value: 'low', label: 'Rendah' },
                                        {
                                            value: 'not_qualified',
                                            label: 'Kurang cocok',
                                        },
                                    ]}
                                />
                            </div>
                            <button className={btn('ghost')}>Cari</button>
                        </form>

                        {rows.length === 0 ? (
                            <EmptyState
                                title="Belum ada lead dengan nomor WhatsApp"
                                description="Tambahkan nomor seluler pada lead, atau jalankan audit website untuk mencarinya."
                            />
                        ) : (
                            <Card className="[&>div]:p-0">
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-3 text-sm">
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={allChosen}
                                            disabled={
                                                !bulk || selectable.length === 0
                                            }
                                            onCheckedChange={() =>
                                                setSelected(
                                                    allChosen ? [] : selectable,
                                                )
                                            }
                                        />
                                        <span>{`${ready.length} siap kirim · ${rows.length - ready.length} tidak bisa dikirim`}</span>
                                    </label>
                                    <button
                                        className={btn('primary')}
                                        disabled={
                                            !bulk ||
                                            imageBlocked ||
                                            stale ||
                                            chosen.length === 0
                                        }
                                        onClick={() => setConfirmBulk(true)}
                                    >
                                        <Send className="size-4" />
                                        {`Kirim massal (${chosen.length})`}
                                    </button>
                                </div>
                                {!bulk && (
                                    <p className="border-b bg-muted/40 px-5 py-3 text-xs">
                                        Kirim massal butuh mode Gateway atau
                                        Ekstensi browser. Atur di{' '}
                                        <Link
                                            href="/whatsapp/settings"
                                            className="underline"
                                        >
                                            Pengaturan WhatsApp
                                        </Link>
                                        .
                                    </p>
                                )}
                                {imageBlocked && (
                                    <p className="border-b bg-amber-500/10 px-5 py-3 text-xs">
                                        Template ini punya gambar, tetapi
                                        gateway belum diatur untuk gambar. Isi
                                        di{' '}
                                        <Link
                                            href="/whatsapp/settings"
                                            className="underline"
                                        >
                                            Pengaturan WhatsApp
                                        </Link>
                                        .
                                    </p>
                                )}
                                {bulk && bulkLimit === 0 && (
                                    <p className="border-b bg-amber-500/10 px-5 py-3 text-xs">
                                        Batas pesan harian gateway sudah
                                        tercapai.
                                    </p>
                                )}
                                {bulk && stale && (
                                    <p className="border-b bg-amber-500/10 px-5 py-3 text-xs">
                                        Teks template berubah. Perbarui
                                        pratinjau sebelum kirim massal.
                                    </p>
                                )}
                                <ul className="divide-y">
                                    {rows.map((r) => (
                                        <li
                                            key={r.lead_id}
                                            className="flex gap-3 px-5 py-4"
                                        >
                                            <Checkbox
                                                className="mt-1"
                                                aria-label={`Pilih ${r.name}`}
                                                checked={chosen.some(
                                                    (c) =>
                                                        c.lead_id === r.lead_id,
                                                )}
                                                disabled={
                                                    !bulk || r.blocked !== null
                                                }
                                                onCheckedChange={() =>
                                                    toggle(r.lead_id)
                                                }
                                            />
                                            <div className="min-w-0 flex-1 space-y-2">
                                                <div className="flex flex-wrap items-start justify-between gap-2">
                                                    <div className="min-w-0">
                                                        <Link
                                                            href={`/leads/${r.lead_id}`}
                                                            className="block truncate font-medium hover:underline"
                                                            data-no-i18n
                                                        >
                                                            {r.name}
                                                        </Link>
                                                        <p className="text-xs text-muted-foreground">
                                                            <span data-no-i18n>
                                                                {[
                                                                    r.city,
                                                                    `+${r.phone}`,
                                                                ]
                                                                    .filter(
                                                                        Boolean,
                                                                    )
                                                                    .join(
                                                                        ' · ',
                                                                    )}
                                                            </span>
                                                            {' · '}
                                                            <span>
                                                                {
                                                                    SOURCE[
                                                                        r.source
                                                                    ]
                                                                }
                                                            </span>
                                                        </p>
                                                    </div>
                                                    <ScoreBadge
                                                        score={r.score}
                                                        band={r.band}
                                                    />
                                                </div>
                                                {r.last && (
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <WaStatusBadge
                                                            status={
                                                                r.last.status
                                                            }
                                                        />
                                                        {(r.last.status ===
                                                            'opened' ||
                                                            r.last.status ===
                                                                'unverified') && (
                                                            <WaConfirmButtons
                                                                id={r.last.id}
                                                            />
                                                        )}
                                                    </div>
                                                )}
                                                {r.blocked !== null ? (
                                                    <p className="text-xs text-muted-foreground">
                                                        {r.blocked}
                                                    </p>
                                                ) : (
                                                    <details className="text-xs">
                                                        <summary className="cursor-pointer text-muted-foreground">
                                                            Lihat pesan
                                                        </summary>
                                                        <p
                                                            className="mt-2 rounded-lg bg-muted/50 p-3 break-words whitespace-pre-wrap"
                                                            data-no-i18n
                                                        >
                                                            {r.message}
                                                        </p>
                                                    </details>
                                                )}
                                                <div className="flex flex-wrap gap-2">
                                                    {r.blocked === null && (
                                                        <button
                                                            className={btn(
                                                                'ghost',
                                                            )}
                                                            onClick={() =>
                                                                open(r)
                                                            }
                                                        >
                                                            <MessageCircle className="size-4" />{' '}
                                                            Kirim
                                                        </button>
                                                    )}
                                                    <button
                                                        className="inline-flex min-h-9 items-center gap-1.5 rounded-md px-2 text-xs text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                        onClick={() =>
                                                            setSuppressing(r)
                                                        }
                                                    >
                                                        <Ban className="size-3.5" />{' '}
                                                        Jangan hubungi
                                                    </button>
                                                </div>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        )}
                    </div>
                </div>

                {target && (
                    <WaSendDialog
                        key={target.leadId}
                        target={target}
                        onClose={() => setTarget(null)}
                    />
                )}
                <ConfirmDialog
                    open={confirmBulk}
                    onOpenChange={setConfirmBulk}
                    title={`Kirim ke ${chosen.length} lead?`}
                    description={
                        <span className="block space-y-2">
                            <span className="block">
                                Pesan dikirim bertahap dengan jeda. Nomor
                                pengirim bisa diblokir WhatsApp bila penerima
                                menganggapnya spam. Contoh pesan pertama:
                            </span>
                            {template.image && (
                                <img
                                    src={template.image}
                                    alt="Lampiran gambar template"
                                    className="max-h-40 w-auto max-w-full rounded-lg border"
                                />
                            )}
                            <span
                                className="block max-h-48 overflow-y-auto rounded-lg bg-muted/50 p-3 text-xs whitespace-pre-wrap"
                                data-no-i18n
                            >
                                {chosen[0]?.message}
                            </span>
                        </span>
                    }
                    confirmLabel="Kirim"
                    danger={false}
                    busy={sending}
                    onConfirm={sendBulk}
                />
                <ConfirmDialog
                    open={!!suppressing}
                    onOpenChange={(o) => !o && setSuppressing(null)}
                    title={`Jangan hubungi “${suppressing?.name ?? ''}” lagi?`}
                    description="Nomor ini diblokir dari semua pengiriman WhatsApp dan pesan di antrean dibatalkan."
                    confirmLabel="Blokir nomor"
                    onConfirm={() => {
                        if (suppressing)
                            router.post(
                                '/whatsapp/suppressions',
                                { phone: suppressing.phone },
                                {
                                    preserveScroll: true,
                                    onFinish: () => setSuppressing(null),
                                },
                            );
                    }}
                />
            </Page>
        </>
    );
}

Index.layout = { breadcrumbs: [{ title: 'WhatsApp', href: '/whatsapp' }] };
