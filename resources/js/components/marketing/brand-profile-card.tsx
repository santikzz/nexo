import { router, usePage } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';

import { SchemaForm } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { SharedData } from '@/types';

const TEXT_FIELDS = ['industry', 'location', 'tone', 'primary_conversion', 'posting_frequency'] as const;
const LONG_FIELDS = ['objective', 'audience', 'differentiator', 'competitors', 'notes'] as const;

export type BrandProfile = Record<(typeof TEXT_FIELDS)[number] | (typeof LONG_FIELDS)[number], string | null>;

const optionalText = (max: number) => z.string().max(max).optional();

const schema = z.object({
    industry: optionalText(255),
    location: optionalText(255),
    tone: optionalText(255),
    primary_conversion: optionalText(255),
    posting_frequency: optionalText(255),
    objective: optionalText(2000),
    audience: optionalText(2000),
    differentiator: optionalText(2000),
    competitors: optionalText(2000),
    notes: optionalText(5000),
});

interface Props {
    projectUuid: string;
    profile: BrandProfile;
    canManage: boolean;
}

export function BrandProfileCard({ projectUuid, profile, canManage }: Props) {
    const { errors } = usePage<SharedData>().props;
    const [loading, setLoading] = useState(false);

    // built per render so labels follow the current language
    const fields: FieldConfig[] = [
        ...TEXT_FIELDS.map((name) => ({
            name,
            component: 'input' as const,
            label: t(`marketing:${name}`),
            placeholder: t(`marketing:${name}_placeholder`),
        })),
        ...LONG_FIELDS.map((name) => ({
            name,
            component: 'textarea' as const,
            label: t(`marketing:${name}`),
            placeholder: t(`marketing:${name}_placeholder`),
            rows: 3,
            colSpan: 2 as const,
        })),
    ];

    const defaultValues = Object.fromEntries(Object.entries(profile).map(([key, value]) => [key, value ?? '']));

    const onSubmit = (data: z.infer<typeof schema>) => {
        setLoading(true);
        router.put(`/dashboard/projects/${projectUuid}/marketing/profile`, data, {
            preserveScroll: true,
            onFinish: () => setLoading(false),
        });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('marketing:profile_title')}</CardTitle>
                <CardDescription>{t('marketing:profile_description')}</CardDescription>
            </CardHeader>
            <CardContent>
                <SchemaForm
                    schema={schema}
                    fields={fields}
                    defaultValues={defaultValues}
                    serverErrors={errors}
                    loading={loading}
                    disabled={!canManage}
                    onlySubmitIfDirty
                    onSubmit={onSubmit}
                    submitLabel={t('common:save')}
                    submitIcon={Save}
                />
            </CardContent>
        </Card>
    );
}
