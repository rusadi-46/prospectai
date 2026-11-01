import { Head, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import {
    Card,
    Page,
    PageHeader,
    StatusPill,
    btn,
    field,
    rupiah,
} from '@/components/prospectai/ui';

type Item = {
    id: number;
    service_name: string;
    quantity: number;
    unit_price: string;
    subtotal: string;
};
type Proposal = {
    id: number;
    title: string;
    proposal_number: string;
    status: string;
    total_amount: string;
    currency: string;
    content: {
        executive_summary?: string;
        current_assessment?: unknown[];
        opportunities?: unknown[];
        recommended_services?: string[];
        investment_note?: string;
        assumptions?: string[];
    } | null;
    items: Item[];
    lead: {
        id: number;
        business_name: string;
        email: string | null;
        contacts: { id: number; email: string }[];
    };
};

const text = (v: unknown): string =>
    typeof v === 'string'
        ? v
        : v && typeof v === 'object'
          ? String(
                (v as Record<string, unknown>).title ??
                    (v as Record<string, unknown>).service ??
                    (v as Record<string, unknown>).description ??
                    '',
            )
          : '';

export default function Show({ proposal }: { proposal: Proposal }) {
    const emails = [
        ...new Set([
            ...(proposal.lead.contacts ?? []).map((c) => c.email),
            ...(proposal.lead.email ? [proposal.lead.email] : []),
        ]),
    ];
    const [to, setTo] = useState(emails[0] ?? '');
    const c = proposal.content ?? {};
    const list = (title: string, rows?: unknown[]) =>
        rows &&
        rows.length > 0 && (
            <div>
                <h3 className="mb-1.5 text-sm font-medium">{title}</h3>
                <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                    {rows.map((r, i) => (
                        <li key={i}>{text(r)}</li>
                    ))}
                </ul>
            </div>
        );

    return (
        <>
            <Head title={proposal.title} />
            <Page className="max-w-4xl">
                <PageHeader
                    title={proposal.lead.business_name}
                    description={
                        <span className="flex items-center gap-2">
                            {proposal.proposal_number}{' '}
                            <StatusPill status={proposal.status} />
                        </span>
                    }
                    actions={
                        <>
                            <a
                                className={btn('ghost')}
                                href={`/sales/proposals/${proposal.id}/print`}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <Printer className="size-4" /> Cetak / PDF
                            </a>
                            {proposal.status === 'draft' && (
                                <button
                                    className={btn('primary')}
                                    onClick={() =>
                                        router.post(
                                            `/proposals/${proposal.id}/approve`,
                                        )
                                    }
                                >
                                    Setujui proposal
                                </button>
                            )}
                        </>
                    }
                />

                <Card title="Isi proposal">
                    <div className="space-y-5">
                        {c.executive_summary && (
                            <p className="text-sm">{c.executive_summary}</p>
                        )}
                        {list('Temuan', c.current_assessment)}
                        {list('Peluang', c.opportunities)}
                        {list(
                            'Layanan yang direkomendasikan',
                            c.recommended_services,
                        )}
                        {c.investment_note && (
                            <p className="text-xs text-muted-foreground">
                                {c.investment_note}
                            </p>
                        )}
                    </div>
                </Card>

                <Card title="Rincian harga">
                    {proposal.items.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada item harga. Atur layanan dan harga di{' '}
                            <a className="underline" href="/sales/services">
                                katalog layanan
                            </a>
                            , lalu susun penawaran di{' '}
                            <a
                                className="underline"
                                href="/sales/proposals/create"
                            >
                                proposal builder
                            </a>
                            .
                        </p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {proposal.items.map((i) => (
                                <li
                                    key={i.id}
                                    className="flex justify-between gap-3 py-2"
                                >
                                    <span>
                                        {i.service_name} × {i.quantity}
                                    </span>
                                    <span className="tabular-nums">
                                        {rupiah(i.subtotal)}
                                    </span>
                                </li>
                            ))}
                            <li className="flex justify-between py-2 font-medium">
                                <span>Total</span>
                                <span className="tabular-nums">
                                    {rupiah(proposal.total_amount)}
                                </span>
                            </li>
                        </ul>
                    )}
                </Card>

                {proposal.status === 'approved' && (
                    <Card title="Kirim lewat email">
                        <p className="mb-3 text-sm text-muted-foreground">
                            Membuat draft email. Draft harus Anda setujui lagi
                            di Outreach sebelum benar-benar dikirim.
                        </p>
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <input
                                className={field}
                                type="email"
                                placeholder="email penerima"
                                value={to}
                                onChange={(e) => setTo(e.target.value)}
                                list="lead-emails"
                            />
                            <datalist id="lead-emails">
                                {emails.map((e) => (
                                    <option key={e} value={e} />
                                ))}
                            </datalist>
                            <button
                                className={btn('primary') + ' shrink-0'}
                                disabled={!to}
                                onClick={() =>
                                    router.post(
                                        `/leads/${proposal.lead.id}/proposals/${proposal.id}/email-draft`,
                                        { recipient_email: to },
                                    )
                                }
                            >
                                Buat draft
                            </button>
                        </div>
                    </Card>
                )}
            </Page>
        </>
    );
}

Show.layout = {
    breadcrumbs: [
        { title: 'Proposals', href: '/proposals' },
        { title: 'Detail', href: '#' },
    ],
};
