import { Select2 } from '@/components/select2';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Globe, MapPin, Pencil, Phone, Plus, Star, Trash2 } from 'lucide-react';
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
import { ConfirmDialog } from '@/components/prospectai/confirm-dialog';
import { LeadFormDialog } from '@/components/prospectai/lead-form';
import { WaInvalidBadge } from '@/components/prospectai/whatsapp';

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
    source_metadata: { user_rating_count?: number | null; crawl_engine?: string } | null;
    wa_invalid: boolean;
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
    return (
        <>
            <button className={btn('ghost')} onClick={() => setOpen(true)}>
                <Plus className="size-4" /> Tambah manual
            </button>
            <LeadFormDialog open={open} onOpenChange={setOpen} />
        </>
    );
}

/** Edit / delete controls shared by the table row and the mobile card. */
function RowActions({ lead, onEdit, onDelete }: { lead: Lead; onEdit: (l: Lead) => void; onDelete: (l: Lead) => void }) {
    return (
        <div className="flex items-center justify-end gap-1">
            <button
                type="button"
                title="Edit lead"
                aria-label={`Edit ${lead.business_name}`}
                className="rounded-md p-1.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                onClick={() => onEdit(lead)}
            >
                <Pencil className="size-4" />
            </button>
            <button
                type="button"
                title="Hapus lead"
                aria-label={`Hapus ${lead.business_name}`}
                className="rounded-md p-1.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                onClick={() => onDelete(lead)}
            >
                <Trash2 className="size-4" />
            </button>
        </div>
    );
}

export default function Index({ leads, filters, statuses, totals }: Props) {
    const [q, setQ] = useState(filters.search ?? '');
    const first = useRef(true);
    const [editing, setEditing] = useState<Lead | null>(null);
    const [deleting, setDeleting] = useState<Lead | null>(null);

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
        <div className="min-w-0 sm:w-auto sm:min-w-[11rem]">
            <Select2
                aria-label={label}
                placeholder={label}
                clearable
                value={filters[name] ?? ''}
                onChange={(v) => go({ ...filters, search: q, [name]: v })}
                options={options.map(([v, l]) => ({ value: v, label: l }))}
            />
        </div>
    );

    return (
        <>
            <Head title="Leads" />
            <Page>
                <PageHeader
                    eyebrow="Cari klien" title="Leads"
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
                                    {`Audit ${totals.uncrawled} website teratas`}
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
                        <ul className="grid grid-cols-1 gap-3 md:hidden">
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
                                        <div className="mt-2 flex justify-end">
                                            <RowActions lead={l} onEdit={setEditing} onDelete={setDeleting} />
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
                                            {l.wa_invalid && <WaInvalidBadge />}
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>

                        {/* Desktop: table */}
                        <Card className="hidden overflow-hidden p-0 md:block [&>div]:p-0">
                            <table className="w-full text-[0.9rem]">
                                <thead className="eyebrow border-b bg-muted/40 text-left">
                                    <tr>
                                        <th className="px-5 py-3 font-semibold">
                                            Bisnis
                                        </th>
                                        <th className="px-5 py-3 font-semibold">
                                            Website
                                        </th>
                                        <th className="px-5 py-3 font-semibold">
                                            Kontak
                                        </th>
                                        <th className="px-5 py-3 font-semibold">
                                            Skor
                                        </th>
                                        <th className="px-5 py-3 font-semibold">
                                            Status
                                        </th>
                                        <th className="w-24 px-3 py-3 text-right font-semibold">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {leads.data.map((l) => (
                                        <tr
                                            key={l.id}
                                            className="hover:bg-muted/30"
                                        >
                                            <td className="max-w-[18rem] px-5 py-4">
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
                                            <td className="px-5 py-4 text-[0.8125rem]">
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
                                            <td className="px-5 py-4 text-[0.8125rem] text-muted-foreground">
                                                {l.phone ?? '—'}
                                                {l.wa_invalid && (
                                                    <span className="mt-1 block">
                                                        <WaInvalidBadge />
                                                    </span>
                                                )}
                                                {l.email && (
                                                    <span className="block truncate">
                                                        {l.email}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-5 py-4">
                                                <ScoreBadge
                                                    score={l.lead_score}
                                                    band={l.score_band}
                                                />
                                            </td>
                                            <td className="px-5 py-4">
                                                <StatusPill status={l.status} />
                                            </td>
                                            <td className="px-3 py-4">
                                                <RowActions lead={l} onEdit={setEditing} onDelete={setDeleting} />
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
                <LeadFormDialog
                    open={!!editing}
                    onOpenChange={(o) => !o && setEditing(null)}
                    lead={editing}
                />
                <ConfirmDialog
                    open={!!deleting}
                    onOpenChange={(o) => !o && setDeleting(null)}
                    title={`Hapus “${deleting?.business_name ?? ''}”?`}
                    description="Lead disembunyikan dari semua daftar. Data tetap tersimpan di database dan bisa dipulihkan oleh admin."
                    onConfirm={() => {
                        if (deleting)
                            router.delete(`/leads/${deleting.id}`, {
                                preserveScroll: true,
                                onFinish: () => setDeleting(null),
                            });
                    }}
                />
            </Page>
        </>
    );
}

Index.layout = { breadcrumbs: [{ title: 'Leads', href: '/leads' }] };
