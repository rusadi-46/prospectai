import { Head, router } from '@inertiajs/react';
import {
    Card,
    EmptyState,
    Page,
    PageHeader,
    StatusPill,
    btn,
} from '@/components/prospectai/ui';

type M = {
    id: number;
    subject: string;
    recipient_email: string;
    body: string;
    status: string;
};

export default function Index({ messages }: { messages: { data: M[] } }) {
    return (
        <>
            <Head title="Outreach" />
            <Page className="max-w-4xl">
                <PageHeader
                    title="Outreach email"
                    description="Setiap email melewati dua langkah manusia: setujui draft, lalu kirim. Penerima yang berhenti berlangganan otomatis diblokir."
                />
                {messages.data.length === 0 ? (
                    <EmptyState
                        title="Belum ada draft email"
                        description="Buat draft dari halaman proposal yang sudah disetujui."
                    />
                ) : (
                    <div className="space-y-3">
                        {messages.data.map((m) => (
                            <Card key={m.id}>
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">
                                            {m.subject}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            Kepada: {m.recipient_email}
                                        </p>
                                    </div>
                                    <StatusPill status={m.status} />
                                </div>
                                <p className="mt-3 text-sm whitespace-pre-wrap text-muted-foreground">
                                    {m.body}
                                </p>
                                <div className="mt-4 flex gap-2">
                                    {m.status === 'draft' && (
                                        <button
                                            className={btn('ghost')}
                                            onClick={() =>
                                                router.post(
                                                    `/outreach/${m.id}/approve`,
                                                )
                                            }
                                        >
                                            Setujui draft
                                        </button>
                                    )}
                                    {m.status === 'approved' && (
                                        <button
                                            className={btn('primary')}
                                            onClick={() => {
                                                if (
                                                    confirm(
                                                        `Kirim email ini ke ${m.recipient_email} sekarang?`,
                                                    )
                                                )
                                                    router.post(
                                                        `/outreach/${m.id}/send`,
                                                    );
                                            }}
                                        >
                                            Kirim email
                                        </button>
                                    )}
                                </div>
                            </Card>
                        ))}
                    </div>
                )}
            </Page>
        </>
    );
}

Index.layout = { breadcrumbs: [{ title: 'Outreach', href: '/outreach' }] };
