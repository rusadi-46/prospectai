import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { prospectApi } from '../../lib/prospectai-api';
import ProspectAiLayout from '../../layouts/prospectai-layout';
import PageHeading from '../../components/prospectai/page-heading';

type Prompt = {
    id: number;
    prompt_key: string;
    version: number;
    system_prompt: string;
    is_active: boolean;
    created_at: string;
};
export default function Prompts({
    prompts,
    canManage,
}: {
    prompts: Prompt[];
    canManage: boolean;
}) {
    const [show, setShow] = useState(false);
    const form = useForm({ prompt_key: '', system_prompt: '' });
    return (
        <ProspectAiLayout title="Prompt Versions">
            <Head title="Prompt Versions" />
            <PageHeading
                title="Prompt version control"
                description="Keep prompt history immutable and activate reviewed versions."
                action={
                    canManage ? (
                        <button
                            onClick={() => setShow(!show)}
                            className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2.5 text-sm font-semibold text-primary-foreground"
                        >
                            New version
                        </button>
                    ) : null
                }
            />
            {show && (
                <section className="mb-5 rounded-2xl border bg-card p-5">
                    <form
                        onSubmit={async (e) => {
                            e.preventDefault();
                            try {
                                await prospectApi(
                                    '/ai-prompts',
                                    'POST',
                                    form.data,
                                );
                                setShow(false);
                                form.reset();
                                router.reload();
                            } catch (err) {
                                window.alert((err as Error).message);
                            }
                        }}
                        className="space-y-3"
                    >
                        <input
                            value={form.data.prompt_key}
                            onChange={(e) =>
                                form.setData('prompt_key', e.target.value)
                            }
                            placeholder="prompt_key (e.g. lead.research)"
                            className="w-full rounded-lg border px-3 py-2 text-sm"
                        />
                        <textarea
                            value={form.data.system_prompt}
                            onChange={(e) =>
                                form.setData('system_prompt', e.target.value)
                            }
                            rows={7}
                            placeholder="System prompt..."
                            className="w-full rounded-lg border px-3 py-2 text-sm"
                        />
                        <button
                            disabled={form.processing}
                            className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-sm font-semibold text-primary-foreground"
                        >
                            Save new version
                        </button>
                    </form>
                </section>
            )}
            <div className="space-y-3">
                {prompts.map((p) => (
                    <article
                        key={p.id}
                        className="rounded-2xl border bg-card p-4"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <div className="font-semibold">
                                    {p.prompt_key}{' '}
                                    <span className="text-xs text-muted-foreground">
                                        v{p.version}
                                    </span>
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {new Date(p.created_at).toLocaleString()}
                                </div>
                            </div>
                            <div className="flex items-center gap-2">
                                {p.is_active ? (
                                    <span className="rounded-full bg-teal-50 px-2.5 py-1 text-xs text-teal-800">
                                        Active
                                    </span>
                                ) : (
                                    canManage && (
                                        <button
                                            onClick={async () => {
                                                try {
                                                    await prospectApi(
                                                        `/ai-prompts/${p.id}/activate`,
                                                        'POST',
                                                        {},
                                                    );
                                                    router.reload();
                                                } catch (e) {
                                                    window.alert(
                                                        (e as Error).message,
                                                    );
                                                }
                                            }}
                                            className="rounded-lg border px-3 py-1.5 text-xs"
                                        >
                                            Activate
                                        </button>
                                    )
                                )}
                            </div>
                        </div>
                        <details className="mt-3">
                            <summary className="cursor-pointer text-xs text-foreground">
                                View system prompt
                            </summary>
                            <pre className="mt-2 rounded-lg bg-muted/40 p-3 text-xs whitespace-pre-wrap">
                                {p.system_prompt}
                            </pre>
                        </details>
                    </article>
                ))}
            </div>
            {prompts.length === 0 && (
                <div className="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground">
                    No prompt versions recorded yet.
                </div>
            )}
        </ProspectAiLayout>
    );
}
