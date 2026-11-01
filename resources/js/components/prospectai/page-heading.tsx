import type { ReactNode } from 'react';
import { PageHeader } from '@/components/prospectai/ui';

export default function PageHeading({
    title,
    description,
    action,
}: {
    title: string;
    description?: string;
    action?: ReactNode;
}) {
    return (
        <PageHeader title={title} description={description} actions={action} />
    );
}
