import { Head, Link, router, useForm } from '@inertiajs/react';
import { Globe, MapPin, Phone, Plus, Star } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    Card,
    EmptyState,
    Page,
    PageHeader,
    ScoreBadge,
    StatusPill,
    btn,
    field,
    statusLabel,
} from '@/components/prospectai/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

type Lead = {
    id: number;
    business_name: string;
    category: string | null;
    city: string | null;
    address: string | null;
    website_url: string | null;
    phone: string | null;
    email: string | null;
    business_rating: string | null;
    lead_score: number;
    score_band: string;
    status: string;
    last_crawled_at: string | null;
    source_metadata: { user_rating_count?: number | null } | null;
};
type Filters = {
    search?: string;
    status?: string;
    band?: string;
    website?: string;
    sort?: string;
};
type Props = {
    leads: {
        data: Lead[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        total: number;
    };
    filters: Filters;
    statuses: string[];
    totals: { all: number; uncrawled: number };
};

const host = (u: string | null) =>
    u ? u.replace(/^https?:\/\/(www\.)?/, '').replace(/\/.*$/, '') : null;

function AddLead() {
    const [open, setOpen] = useState(false);
    const form = useForm({
        business_name: '',
        website_url: '',
        category: '',
        email: '',
        phone: '',
        city: '',
        country: 'Indonesia',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/leads', {
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };
    const input = (
        name:
            | 'business_name'
            | 'website_url'
            | 'category'
            | 'email'
            | 'phone'
            | 'city',
        label: string,
        required = false,
    ) => (
        <div>
            <label className="mb-1 block text-xs font-medium text-muted-foreground">
                {label}
            </label>
            <input
                className={field}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                required={required}
            />
            {form.errors[name] && (
                <p className="mt-1 text-xs text-destructive">
                    {form.errors[name]}
                </p>
            )}
        </div>
    );
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <button className={btn('ghost')}>
                    <Plus className="size-4" /> Tambah manual
                </button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Tambah lead</DialogTitle>
                    <DialogDescription>
                        Isi yang Anda tahu. Skor dihitung otomatis.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                    <div className="sm:col-span-2">
                        {input('business_name', 'Nama bisnis *', true)}
                    </div>
                    <div className="sm:col-span-2">
                        {input('website_url', 'Website (https://…)')}
                    </div>
                    {input('category', 'Kategori')}
                    {input('city', 'Kota')}
                    {input('phone', 'Telepon / WhatsApp')}
                    {input('email', 'Email')}
                    <button
                        className={btn('primary') + ' sm:col-span-2'}
                        disabled={form.processing}
                    >
                        Simpan
                    </button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Index({ leads, filters, statuses, totals }: Props) {
    const [q, setQ] = useState(filters.search ?? '');
    const first = useRef(true);

    const go = (next: Filters) => {
        const clean = Object.fromEntries(
            Object.entries(next).filter(([, v]) => v),
        ) as Record<string, string>;
        router.get('/leads', clean, { preserveState: true, replace: true });
    };

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const t = setTimeout(() => go({ ...filters, search: q }), 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    const select = (
        name: keyof Filters,
        options: [string, string][],
        label: string,
    ) => (
        <select
            aria-label={label}
            className={field + ' sm:w-auto'}
            value={filters[name] ?? ''}
            onChange={(e) =>
                go({ ...filters, search: q, [name]: e.target.value })
            }
        >
            <option value="">{label}</option>
            {options.map(([v, l]) => (
                <option key={v} value={v}>
                    {l}
                </option>
            ))}
        </select>
    );

    return (
        <>
            <Head title="Leads" />
            <Page>
                <PageHeader
                    title="Leads"
                    description={`${totals.all} bisnis tersimpan. Diurutkan dari yang paling menjanjikan.`}
                    actions={
                        <>
                            {totals.uncrawled > 0 && (
                                <button
                                    className={btn('ghost')}
                                    onClick={() =>
                                        router.post('/leads/crawl-pending')
                                    }
                                >
                                    Audit {totals.uncrawled} website teratas
                                </button>
                            )}
                            <AddLead />
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                    <input
                        className={field + ' col-span-2 sm:max-w-xs'}
                        placeholder="Cari nama, kategori, alamat…"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        aria-label="Cari lead"
                    />
                    {select(
                        'band',
                        [
                            ['high', 'Prioritas tinggi'],
                            ['medium', 'Menjanjikan'],
                            ['low', 'Rendah'],
                            ['not_qualified', 'Kurang cocok'],
                        ],
                        'Semua skor',
                    )}
                    {select(
                        'website',
                        [
                            ['none', 'Tanpa website'],
                            ['has', 'Punya website'],
                        ],
                        'Website: semua',
                    )}
                    {select(
                        'status',
                        statuses.map(
                            (s) => [s, statusLabel(s)] as [string, string],
                        ),
                        'Semua status',
                    )}
                    {select(
                        'sort',
                        [
                            ['score', 'Skor tertinggi'],
                            ['newest', 'Terbaru'],
                            ['name', 'Nama A–Z'],
                        ],
                        'Urutkan',
                    )}
                </div>

                {leads.data.length === 0 ? (
                    <EmptyState
                        title="Tidak ada lead yang cocok"
                        description="Ubah filter, atau cari bisnis baru lewat Discover."
                    />
                ) : (
                    <>
                        {/* Mobile: cards */}
                        <ul className="grid gap-3 md:hidden">
                            {leads.data.map((l) => (
                                <li key={l.id}>
                                    <Link
                                        href={`/leads/${l.id}`}
                                        className="block rounded-2xl border bg-card p-4"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {l.business_name}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {[
                                                        l.category?.replace(
                                                            /_/g,
                                                            ' ',
                                                        ),
                                                        l.city,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                </p>
                                            </div>
                                            <ScoreBadge
                                                score={l.lead_score}
                                                band={l.score_band}
                                            />
                                        </div>
                                        <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                            <span className="inline-flex items-center gap-1">
                                                <Globe className="size-3.5" />
                                                {host(l.website_url) ??
                                                    'tanpa website'}
                                            </span>
                                            {l.phone && (
                                                <span className="inline-flex items-center gap-1">
                                                    <Phone className="size-3.5" />
                                                    {l.phone}
                                                </span>
                                            )}
                                            {l.business_rating && (
                                                <span className="inline-flex items-center gap-1">
                                                    <Star className="size-3.5" />
                                                    {l.business_rating}
                                                </span>
                                            )}
                                            <StatusPill status={l.status} />
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>

                        {/* Desktop: table */}
                        <Card className="hidden overflow-hidden p-0 md:block [&>div]:p-0">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2.5 font-medium">
                                            Bisnis
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Website
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Kontak
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Skor
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Status
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {leads.data.map((l) => (
                                        <tr
                                            key={l.id}
                                            className="hover:bg-muted/30"
                                        >
                                            <td className="max-w-[18rem] px-4 py-3">
                                                <Link
                                                    href={`/leads/${l.id}`}
                                                    className="block truncate font-medium hover:underline"
                                                >
                                                    {l.business_name}
                                                </Link>
                                                <span className="flex items-center gap-1 truncate text-xs text-muted-foreground">
                                                    <MapPin className="size-3 shrink-0" />
                                                    {[
                                                        l.category?.replace(
                                                            /_/g,
                                                            ' ',
                                                        ),
                                                        l.city ?? l.address,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                    {l.business_rating && (
                                                        <>
                                                            <Star className="ml-1 size-3 shrink-0" />
                                                            {l.business_rating}
                                                            {l.source_metadata
                                                                ?.user_rating_count
                                                                ? ` (${l.source_metadata.user_rating_count})`
                                                                : ''}
                                                        </>
                                                    )}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                {l.website_url ? (
                                                    <span className="text-muted-foreground">
                                                        {host(l.website_url)}
                                                    </span>
                                                ) : (
                                                    <span className="rounded-md bg-amber-500/10 px-1.5 py-0.5 font-medium text-amber-700 dark:text-amber-300">
                                                        Tanpa website
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {l.phone ?? '—'}
                                                {l.email && (
                                                    <span className="block truncate">
                                                        {l.email}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <ScoreBadge
                                                    score={l.lead_score}
                                                    band={l.score_band}
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusPill status={l.status} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </Card>

                        <nav
                            className="flex flex-wrap justify-center gap-1"
                            aria-label="Halaman"
                        >
                            {leads.links.map((l, i) =>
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
                    </>
                )}
            </Page>
        </>
    );
}

Index.layout = { breadcrumbs: [{ title: 'Leads', href: '/leads' }] };
