import { Badge } from '@/components/ui/badge';

import type { ClientFormSummary, FormStatus } from './types';

const VARIANTS: Record<FormStatus, 'default' | 'secondary' | 'outline'> = {
    sent: 'outline',
    started: 'secondary',
    submitted: 'default',
};

export function FormStatusBadge({ form }: { form: ClientFormSummary }) {
    return (
        <span className="inline-flex gap-1">
            <Badge variant={VARIANTS[form.status]}>{t(`forms:status_${form.status}`)}</Badge>
            {!form.is_open && <Badge variant="outline">{t('forms:status_closed')}</Badge>}
        </span>
    );
}
