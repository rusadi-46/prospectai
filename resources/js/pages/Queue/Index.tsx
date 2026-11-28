import { Head, router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Card, EmptyState, Page, PageHeader, Stat, StatStrip, btn } from '@/components/prospectai/ui';
import { cn } from '@/lib/utils';
import { confirmAction } from '@/lib/dialogs';

type Q = { name: string; waiting: number | null };
type Pending = { id: number; queue: string; attempts: number; reserved: boolean; available_at: string; job: string };
type Failed = { uuid: string; queue: string; failed_at: string; job: string; error: string };
type Run = {
    id: number; lead_id: number; lead: string | null; status: string; pages: number | null;
    started_at: string | null; finished_at: string | null; engine: string; error: string | null; stale: boolean;
};
type Props = { connection: string; queues: Q[]; pending: Pending[]; failed: Failed[]; failedTotal: number; runs: Run[] };

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'medium' }) : '–');
const duration = (a: string | null, b: string | null) => {
    if (!a || !b) return '–';
    const s = Math.max(0, Math.round((new Date(b).getTime() - new Date(a).getTime()) / 1000));
    return s < 60 ? `${s} dtk` : `${Math.floor(s / 60)} mnt ${s % 60} dtk`;
};
const tone = (status: string, stale: boolean) =>
    stale || status === 'failed'
        ? 'bg-rose-500/10 text-rose-700 dark:text-rose-300'
        : status === 'completed'
          ? 'bg-teal-600/10 text-teal-800 dark:text-teal-300'
          : 'bg-amber-500/10 text-amber-800 dark:text-amber-300';

export default function QueuePage({ connection, queues, pending, failed, failedTotal, runs }: Props) {
    // Refresh every 5 s while the tab is visible; only the data props are re-fetched.
    useEffect(() => {
        const t = setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['queues', 'pending', 'failed', 'failedTotal', 'runs'] });
        }, 5000);
        return () => clearInterval(t);
    }, []);

    const waiting = queues.reduce((n, q) => n + (q.waiting ?? 0), 0);
    const running = runs.filter((r) => r.status === 'running' && !r.stale).length;

    return (
        <>
            <Head title="Queue" />
            <Page>
                <PageHeader
                    eyebrow="Sistem" title="Queue"
                    description={`Pantau job di latar belakang (audit, crawl, intelligence). Driver: ${connection}. Halaman ini diperbarui otomatis tiap 5 detik.`}
                />

                <StatStrip>
                    <Stat label="Menunggu" value={waiting} hint="di semua queue" />
                    <Stat label="Crawl berjalan" value={running} hint="dari 15 terakhir" />
                    <Stat label="Gagal" value={failedTotal} hint="perlu dicek" />
                    <Stat label="Queue" value={queues.length} hint={queues.map((q) => q.name).join(', ')} />
                </StatStrip>

                <Card title="Antrean">
                    <div className="grid gap-3 sm:grid-cols-3">
                        {queues.map((q) => (
                            <div key={q.name} className="rounded-lg border p-3 text-sm">
                                <div className="text-xs text-muted-foreground">{q.name}</div>
                                <div className="font-display text-2xl tabular-nums">{q.waiting ?? '?'}</div>
                                <div className="text-xs text-muted-foreground">{q.waiting === null ? 'driver tidak melapor' : 'menunggu'}</div>
                            </div>
                        ))}
                    </div>
                    {connection !== 'database' && (
                        <p className="mt-3 text-xs text-muted-foreground">
                            Driver “{connection}” hanya melaporkan jumlah antrean, bukan daftar job-nya. Pastikan worker berjalan: <code className="rounded bg-muted px-1">php artisan queue:work</code>.
                        </p>
                    )}
                    {pending.length > 0 && (
                        <div className="mt-4 overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-xs text-muted-foreground"><tr><th className="py-1.5 pr-3">Job</th><th className="pr-3">Queue</th><th className="pr-3">Status</th><th className="pr-3">Percobaan</th><th>Siap sejak</th></tr></thead>
                                <tbody>
                                    {pending.map((j) => (
                                        <tr key={j.id} className="border-t">
                                            <td className="py-1.5 pr-3 font-medium">{j.job}</td><td className="pr-3">{j.queue}</td>
                                            <td className="pr-3">{j.reserved ? 'Diproses' : new Date(j.available_at) > new Date() ? 'Terjadwal' : 'Menunggu'}</td>
                                            <td className="pr-3 tabular-nums">{j.attempts}</td><td>{when(j.available_at)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                <Card
                    title="Job gagal"
                    action={failedTotal > 0 && (
                        <button className={btn('ghost')} onClick={() => router.post('/queue/failed/retry-all', {}, { preserveScroll: true })}>
                            Coba ulang semua
                        </button>
                    )}
                >
                    {failed.length === 0 ? (
                        <EmptyState title="Tidak ada job gagal" />
                    ) : (
                        <ul className="divide-y">
                            {failed.map((j) => (
                                <li key={j.uuid} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 text-sm">
                                        <div className="font-medium">{j.job} <span className="font-normal text-muted-foreground">· {j.queue} · {when(j.failed_at)}</span></div>
                                        <p className="mt-1 break-words text-xs text-muted-foreground">{j.error}</p>
                                    </div>
                                    <div className="flex shrink-0 gap-2">
                                        <button className={btn('ghost')} onClick={() => router.post(`/queue/failed/${j.uuid}/retry`, {}, { preserveScroll: true })}>Coba ulang</button>
                                        <button
                                            className={btn('danger')}
                                            onClick={async () => {
                                                const ok = await confirmAction({
                                                    title: 'Hapus job gagal ini?',
                                                    message: `${j.job} akan dihapus dari daftar dan tidak dijalankan lagi.`,
                                                    confirmLabel: 'Hapus',
                                                    danger: true,
                                                });
                                                if (ok) router.delete(`/queue/failed/${j.uuid}`, { preserveScroll: true });
                                            }}
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    {failedTotal > failed.length && <p className="mt-3 text-xs text-muted-foreground">Menampilkan {failed.length} dari {failedTotal}.</p>}
                </Card>

                <Card title="Crawl terbaru">
                    {runs.length === 0 ? (
                        <EmptyState title="Belum ada crawl" />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-xs text-muted-foreground"><tr><th className="py-1.5 pr-3">Lead</th><th className="pr-3">Status</th><th className="pr-3">Mesin</th><th className="pr-3">Halaman</th><th className="pr-3">Mulai</th><th>Durasi</th></tr></thead>
                                <tbody>
                                    {runs.map((r) => (
                                        <tr key={r.id} className="border-t align-top">
                                            <td className="py-1.5 pr-3">
                                                <a className="font-medium hover:underline" href={`/leads/${r.lead_id}`}>{r.lead ?? `#${r.lead_id}`}</a>
                                                {r.error && <p className="max-w-md break-words text-xs text-muted-foreground">{r.error}</p>}
                                            </td>
                                            <td className="pr-3"><span className={cn('inline-flex rounded-md px-2 py-0.5 text-xs font-medium', tone(r.status, r.stale))}>{r.stale ? 'macet?' : r.status}</span></td>
                                            <td className="pr-3">{r.engine}</td><td className="pr-3 tabular-nums">{r.pages ?? '–'}</td>
                                            <td className="pr-3">{when(r.started_at)}</td><td>{duration(r.started_at, r.finished_at)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            </Page>
        </>
    );
}

QueuePage.layout = { breadcrumbs: [{ title: 'Queue', href: '/queue' }] };
