import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { prospectApi } from '../../lib/prospectai-api';
import ProspectAiLayout from '../../layouts/prospectai-layout';
import PageHeading from '../../components/prospectai/page-heading';

type Workflow = {
    id: number;
    name: string;
    description: string | null;
    status: string;
    created_at: string;
};
type Skill = { key: string; label: string; purpose: string };
export default function Workflows({
    workflows,
    skills,
    canManage,
    canExecute,
}: {
    workflows: Workflow[];
    skills: Skill[];
    canManage: boolean;
    canExecute: boolean;
}) {
    const [show, setShow] = useState(false);
    const form = useForm<{
        name: string;
        description: string;
        steps: Array<{ skill_key: string; provider_candidates: string[] }>;
    }>({
        name: '',
        description: '',
        steps: [
            {
                skill_key: skills[0]?.key ?? '',
                provider_candidates: ['openai-compatible'],
            },
        ],
    });
    const addStep = () =>
        form.setData('steps', [
            ...form.data.steps,
            {
                skill_key: skills[0]?.key ?? '',
                provider_candidates: ['openai-compatible'],
            },
        ]);
    const move = (index: number, delta: number) => {
        const next = [...form.data.steps];
        const target = index + delta;
        if (target < 0 || target >= next.length) return;
        [next[index], next[target]] = [next[target], next[index]];
        form.setData('steps', next);
    };
    const submit = async () => {
        try {
            await prospectApi('/workflows', 'POST', form.data);
            setShow(false);
            form.reset();
            router.reload({ only: ['workflows'] });
        } catch (e) {
            window.alert((e as Error).message);
        }
    };
    return (
        <ProspectAiLayout title="Workflows">
            <Head title="Workflow Builder" />
            <PageHeading
                title="Workflow Builder"
                description="Compose approved AI skills into controlled, auditable workflows."
                action={
                    canManage ? (
                        <button
                            onClick={() => setShow(!show)}
                            className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2.5 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                        >
                            New workflow
                        </button>
                    ) : null
                }
            />
            {show && (
                <section className="mb-6 rounded-2xl border border-border bg-card p-5">
                    <h2 className="font-semibold">Create workflow</h2>
                    <div className="mt-4 grid gap-3 md:grid-cols-2">
                        <input
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            placeholder="Workflow name"
                            className="rounded-lg border px-3 py-2 text-sm"
                        />
                        <input
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                            placeholder="Description (optional)"
                            className="rounded-lg border px-3 py-2 text-sm"
                        />
                    </div>
                    <div className="mt-5 space-y-3">
                        <div className="text-sm font-semibold">
                            Ordered skill steps
                        </div>
                        {form.data.steps.map((step, i) => (
                            <div
                                key={i}
                                className="flex flex-wrap items-center gap-2 rounded-lg border p-3"
                            >
                                <span className="w-7 text-sm text-muted-foreground">
                                    {i + 1}.
                                </span>
                                <select
                                    value={step.skill_key}
                                    onChange={(e) =>
                                        form.setData(
                                            'steps',
                                            form.data.steps.map((s, j) =>
                                                j === i
                                                    ? {
                                                          ...s,
                                                          skill_key:
                                                              e.target.value,
                                                      }
                                                    : s,
                                            ),
                                        )
                                    }
                                    className="min-w-0 flex-1 rounded-lg border px-3 py-2 text-sm"
                                >
                                    {skills.map((skill) => (
                                        <option
                                            key={skill.key}
                                            value={skill.key}
                                        >
                                            {skill.label}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    onClick={() => move(i, -1)}
                                    className="rounded border px-2 py-2 text-xs"
                                >
                                    ↑
                                </button>
                                <button
                                    onClick={() => move(i, 1)}
                                    className="rounded border px-2 py-2 text-xs"
                                >
                                    ↓
                                </button>
                                <button
                                    onClick={() =>
                                        form.setData(
                                            'steps',
                                            form.data.steps.filter(
                                                (_, j) => j !== i,
                                            ),
                                        )
                                    }
                                    disabled={form.data.steps.length === 1}
                                    className="rounded border px-2 py-2 text-xs text-rose-600 disabled:opacity-30"
                                >
                                    Remove
                                </button>
                            </div>
                        ))}
                    </div>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <button
                            onClick={addStep}
                            disabled={form.data.steps.length >= 10}
                            className="rounded-lg border px-3 py-2 text-sm"
                        >
                            Add step
                        </button>
                        <button
                            onClick={submit}
                            disabled={
                                form.processing ||
                                !form.data.name ||
                                !form.data.steps.length
                            }
                            className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                        >
                            Save draft
                        </button>
                        <button
                            onClick={() => setShow(false)}
                            className="rounded-lg border px-4 py-2 text-sm"
                        >
                            Cancel
                        </button>
                    </div>
                    {Object.keys(form.errors).length > 0 && (
                        <p className="mt-3 text-sm text-rose-600">
                            {Object.values(form.errors).join(', ')}
                        </p>
                    )}
                    <p className="mt-3 text-xs text-muted-foreground">
                        New workflows start as drafts. Activate them through the
                        workflow API after review. Every run pauses for human
                        approval.
                    </p>
                </section>
            )}
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {workflows.map((w) => (
                    <article
                        key={w.id}
                        className="rounded-2xl border bg-card p-4"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <h2 className="font-semibold">{w.name}</h2>
                            <span className="rounded-full bg-muted px-2.5 py-1 text-xs">
                                {w.status}
                            </span>
                        </div>
                        <p className="mt-2 min-h-10 text-sm text-muted-foreground">
                            {w.description || 'No description provided.'}
                        </p>
                        <div className="mt-4 flex items-center justify-between">
                            <span className="text-xs text-muted-foreground">
                                Workflow #{w.id}
                            </span>
                            {canExecute && w.status === 'active' && (
                                <button
                                    onClick={async () => {
                                        try {
                                            await prospectApi(
                                                `/workflows/${w.id}/run`,
                                                'POST',
                                                { input: {} },
                                            );
                                            window.alert(
                                                'Workflow run queued for human review.',
                                            );
                                            router.reload();
                                        } catch (e) {
                                            window.alert((e as Error).message);
                                        }
                                    }}
                                    className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-3 py-2 text-xs font-semibold text-primary-foreground"
                                >
                                    Run workflow
                                </button>
                            )}
                        </div>
                    </article>
                ))}
            </div>
            {workflows.length === 0 && (
                <div className="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground">
                    No workflows created yet.
                </div>
            )}
        </ProspectAiLayout>
    );
}
