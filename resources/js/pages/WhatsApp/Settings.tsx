import { Head, router, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import type { FormEvent } from 'react';
import { Card, Page, PageHeader, btn, field } from '@/components/prospectai/ui';
import { WaTabs } from '@/components/prospectai/whatsapp';
import type { WaMode } from '@/components/prospectai/whatsapp';
import { Select2 } from '@/components/select2';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

type Config = {
    mode: WaMode;
    cooldown_days: number;
    daily_cap: number;
    gap_min: number;
    gap_max: number;
    url: string;
    auth_header: string;
    body_type: string;
    body: string;
    image_url: string;
    image_body: string;
    success_contains: string;
    timeout: number;
};
type Preset = Pick<
    Config,
    | 'url'
    | 'auth_header'
    | 'body_type'
    | 'body'
    | 'image_url'
    | 'image_body'
    | 'success_contains'
> & { label: string };
type Props = {
    config: Config;
    hasGatewayToken: boolean;
    hasBrowserToken: boolean;
    modes: Record<string, string>;
    presets: Record<string, Preset>;
    browsers: Record<string, string>;
    queueSync: boolean;
    browserStats: { queued: number; today: number };
};

export default function Settings({
    config,
    hasGatewayToken,
    hasBrowserToken,
    modes,
    presets,
    browsers,
    queueSync,
    browserStats,
}: Props) {
    const form = useForm({ ...config, token: '', clear_token: false });
    const test = useForm({ phone: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/whatsapp/settings', {
            preserveScroll: true,
            // Centang "hapus token" tidak boleh terbawa ke penyimpanan berikutnya.
            onSuccess: () =>
                form.setData((data) => ({
                    ...data,
                    token: '',
                    clear_token: false,
                })),
        });
    };
    const submitTest = (e: FormEvent) => {
        e.preventDefault();
        test.post('/whatsapp/settings/test', { preserveScroll: true });
    };
    const applyPreset = (key: string) => {
        const p = presets[key];
        if (!p) return;
        form.setData({
            ...form.data,
            url: p.url,
            auth_header: p.auth_header,
            body_type: p.body_type,
            body: p.body,
            image_url: p.image_url,
            image_body: p.image_body,
            success_contains: p.success_contains,
        });
    };

    const label = 'mb-1 block text-xs font-medium text-muted-foreground';
    const error = (name: keyof typeof form.data) =>
        form.errors[name] && (
            <p className="mt-1 text-xs text-destructive">{form.errors[name]}</p>
        );
    const number = (
        name: 'cooldown_days' | 'daily_cap' | 'gap_min' | 'gap_max' | 'timeout',
        text: string,
    ) => (
        <div>
            <label className={label} htmlFor={name}>
                {text}
            </label>
            <input
                id={name}
                type="number"
                className={field}
                value={form.data[name]}
                onChange={(e) => form.setData(name, Number(e.target.value))}
            />
            {error(name)}
        </div>
    );
    const text = (
        name: 'url' | 'auth_header' | 'image_url' | 'success_contains',
        title: string,
        placeholder = '',
    ) => (
        <div>
            <label className={label} htmlFor={name}>
                {title}
            </label>
            <input
                id={name}
                className={field}
                placeholder={placeholder}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
            {error(name)}
        </div>
    );

    return (
        <>
            <Head title="Pengaturan WhatsApp" />
            <Page>
                <PageHeader
                    eyebrow="Follow-up"
                    title="Pengaturan WhatsApp"
                    description="Pilih cara mengirim dan batas pengamannya."
                    actions={<WaTabs current="settings" />}
                />

                <p className="rounded-lg bg-amber-500/10 px-4 py-3 text-sm">
                    WhatsApp melarang pesan massal otomatis di aplikasi biasa
                    dan gateway tidak resmi. Nomor pengirim bisa dibatasi atau
                    diblokir. Pakai nomor khusus, volume kecil, dan hanya kirim
                    pesan yang relevan.
                </p>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <form onSubmit={submit} className="space-y-6 lg:col-span-2">
                        <Card title="Cara mengirim">
                            <fieldset className="space-y-2">
                                <legend className="sr-only">
                                    Mode pengiriman
                                </legend>
                                {Object.entries(modes).map(([value, title]) => (
                                    <label
                                        key={value}
                                        className="flex items-start gap-2 text-sm"
                                    >
                                        <input
                                            type="radio"
                                            name="mode"
                                            className="mt-1 accent-primary"
                                            checked={form.data.mode === value}
                                            onChange={() =>
                                                form.setData(
                                                    'mode',
                                                    value as WaMode,
                                                )
                                            }
                                        />
                                        <span>{title}</span>
                                    </label>
                                ))}
                            </fieldset>
                        </Card>

                        <Card title="Batas pengaman">
                            <div className="grid gap-3 sm:grid-cols-2">
                                {number(
                                    'cooldown_days',
                                    'Masa jeda per nomor (hari)',
                                )}
                                {number(
                                    'daily_cap',
                                    'Batas pesan otomatis per hari',
                                )}
                                {number(
                                    'gap_min',
                                    'Jeda minimum antar pesan (detik)',
                                )}
                                {number(
                                    'gap_max',
                                    'Jeda maksimum antar pesan (detik)',
                                )}
                            </div>
                        </Card>

                        {form.data.mode === 'gateway' && (
                            <Card title="Gateway">
                                <div className="space-y-3">
                                    {queueSync && (
                                        <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-xs">
                                            Antrean masih sync: jeda tidak
                                            berlaku. Gunakan antrean database
                                            atau redis dengan worker.
                                        </p>
                                    )}
                                    <Select2
                                        aria-label="Contoh pengaturan penyedia"
                                        placeholder="Isi dari contoh penyedia…"
                                        value=""
                                        onChange={applyPreset}
                                        searchable={false}
                                        options={Object.entries(presets).map(
                                            ([v, p]) => ({
                                                value: v,
                                                label: p.label,
                                            }),
                                        )}
                                    />
                                    {text(
                                        'url',
                                        'URL kirim pesan',
                                        'https://…',
                                    )}
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {text(
                                            'auth_header',
                                            'Nama header token',
                                        )}
                                        <div>
                                            <label
                                                className={label}
                                                htmlFor="token"
                                            >
                                                Token
                                            </label>
                                            <input
                                                id="token"
                                                type="password"
                                                autoComplete="new-password"
                                                className={field}
                                                placeholder={
                                                    hasGatewayToken
                                                        ? 'Tersimpan. Isi untuk mengganti.'
                                                        : ''
                                                }
                                                value={form.data.token}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'token',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            {error('token')}
                                        </div>
                                    </div>
                                    {hasGatewayToken && (
                                        <label className="flex items-center gap-2 text-xs">
                                            <Checkbox
                                                checked={form.data.clear_token}
                                                onCheckedChange={(v) =>
                                                    form.setData(
                                                        'clear_token',
                                                        v === true,
                                                    )
                                                }
                                            />
                                            <span>Hapus token tersimpan</span>
                                        </label>
                                    )}
                                    <div>
                                        <span className={label}>Tipe body</span>
                                        <Select2
                                            aria-label="Tipe body"
                                            value={form.data.body_type}
                                            onChange={(v) =>
                                                v &&
                                                form.setData('body_type', v)
                                            }
                                            searchable={false}
                                            options={[
                                                {
                                                    value: 'json',
                                                    label: 'JSON',
                                                },
                                                {
                                                    value: 'form',
                                                    label: 'Form',
                                                },
                                            ]}
                                        />
                                    </div>
                                    <div>
                                        <label className={label} htmlFor="body">
                                            Templat body
                                        </label>
                                        <textarea
                                            id="body"
                                            className={cn(
                                                field,
                                                'h-28 py-2 font-mono text-xs',
                                            )}
                                            value={form.data.body}
                                            onChange={(e) =>
                                                form.setData(
                                                    'body',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        {error('body')}
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            <code>
                                                {
                                                    '{phone} {phone_local} {message}'
                                                }
                                            </code>
                                        </p>
                                    </div>
                                    <div className="space-y-3 border-t pt-3">
                                        <h3 className="text-sm font-medium">
                                            Pesan bergambar
                                        </h3>
                                        <p className="text-xs text-muted-foreground">
                                            Wajib diisi bila template memakai
                                            gambar. Gateway mengunduh gambar
                                            dari aplikasi ini, jadi APP_URL
                                            harus bisa diakses gateway.
                                        </p>
                                        {text(
                                            'image_url',
                                            'URL kirim gambar (kosong = sama dengan URL pesan)',
                                        )}
                                        <div>
                                            <label
                                                className={label}
                                                htmlFor="image_body"
                                            >
                                                Body pesan bergambar
                                            </label>
                                            <textarea
                                                id="image_body"
                                                className={cn(
                                                    field,
                                                    'h-28 py-2 font-mono text-xs',
                                                )}
                                                value={form.data.image_body}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'image_body',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            {error('image_body')}
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                <code>
                                                    {
                                                        '{phone} {phone_local} {message} {image_url} {image_mime}'
                                                    }
                                                </code>
                                            </p>
                                        </div>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {text(
                                            'success_contains',
                                            'Kata kunci sukses pada respons (opsional)',
                                        )}
                                        {number(
                                            'timeout',
                                            'Batas waktu (detik)',
                                        )}
                                    </div>
                                </div>
                            </Card>
                        )}

                        <button
                            className={btn('primary')}
                            disabled={form.processing}
                        >
                            Simpan pengaturan
                        </button>
                    </form>

                    <div className="space-y-6">
                        {config.mode === 'browser' && hasBrowserToken && (
                            <Card title="Ekstensi browser">
                                <p className="text-sm text-muted-foreground">{`Menunggu: ${browserStats.queued} · Diambil hari ini: ${browserStats.today}`}</p>
                                <div className="mt-3 flex flex-col gap-2">
                                    {Object.entries(browsers).map(
                                        ([key, name]) => (
                                            <a
                                                key={key}
                                                href={`/whatsapp/extension/${key}`}
                                                className={btn('ghost')}
                                            >
                                                <Download className="size-4" />{' '}
                                                {name}
                                            </a>
                                        ),
                                    )}
                                </div>
                                <ol className="mt-3 list-decimal space-y-1.5 pl-4 text-xs text-muted-foreground">
                                    <li>Unduh lalu ekstrak file zip.</li>
                                    <li>
                                        Chrome: buka chrome://extensions,
                                        aktifkan Developer mode, pilih Load
                                        unpacked.
                                    </li>
                                    <li>
                                        Firefox: buka about:debugging, pilih
                                        Load Temporary Add-on.
                                    </li>
                                    <li>
                                        Buka WhatsApp Web, login, lalu tekan
                                        Mulai pada panel di kiri bawah.
                                    </li>
                                </ol>
                                <p className="mt-3 text-xs text-muted-foreground">
                                    File zip berisi token. Jangan dibagikan ke
                                    orang lain.
                                </p>
                                <button
                                    className={btn('danger') + ' mt-3'}
                                    onClick={() =>
                                        router.post(
                                            '/whatsapp/settings/browser-token',
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Buat ulang token
                                </button>
                            </Card>
                        )}

                        {config.mode !== 'manual' && (
                            <Card title="Pesan uji">
                                <p className="text-sm text-muted-foreground">
                                    Kirim ke nomor Anda sendiri untuk memastikan
                                    sambungan.
                                </p>
                                <form
                                    onSubmit={submitTest}
                                    className="mt-3 flex gap-2"
                                >
                                    <input
                                        className={cn(field, 'min-w-0')}
                                        inputMode="tel"
                                        placeholder="0812…"
                                        aria-label="Nomor uji"
                                        value={test.data.phone}
                                        onChange={(e) =>
                                            test.setData(
                                                'phone',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <button
                                        className={
                                            btn('ghost') +
                                            ' shrink-0 whitespace-nowrap'
                                        }
                                        disabled={test.processing}
                                    >
                                        Kirim uji
                                    </button>
                                </form>
                                {test.errors.phone && (
                                    <p className="mt-1 text-xs text-destructive">
                                        {test.errors.phone}
                                    </p>
                                )}
                            </Card>
                        )}
                    </div>
                </div>
            </Page>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [
        { title: 'WhatsApp', href: '/whatsapp' },
        { title: 'Pengaturan', href: '/whatsapp/settings' },
    ],
};
