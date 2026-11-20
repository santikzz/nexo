import { Link, router, usePage } from '@inertiajs/react';
import { ExternalLink, Plus, Save, X } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';

import { AdminLayout } from '@/components/admin/admin-layout';
import { ColorSwatches } from '@/components/color-swatches';
import { fileFieldValue, SchemaForm, toFormData } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import SettingsLayout, { settingsBreadcrumb } from '@/layouts/settings/layout';
import { type BreadcrumbItem, type SharedData } from '@/types';

const MAX_LINKS = 5;

const schema = z.object({
    name: z.string().min(2),
    email: z.string().email(),
    avatar: z.any().optional(),
    banner: z.any().optional(),
    title: z.string().max(80).optional().or(z.literal('')),
    pronouns: z.string().max(40).optional().or(z.literal('')),
    timezone: z.string().optional().or(z.literal('')),
    bio: z.string().max(1000).optional().or(z.literal('')),
    banner_color: z.string().nullable().optional(),
    links: z.array(z.string()).optional(),
});

// every IANA zone the browser knows, plus the saved one: browsers list canonical
// names (America/Buenos_Aires) while a saved zone may use an alias
const timezones = (saved: string | null): string[] => {
    let zones: string[] = [];
    try {
        zones = Intl.supportedValuesOf('timeZone');
    } catch {
        zones = [];
    }
    return saved && !zones.includes(saved) ? [saved, ...zones] : zones;
};

function LinksField({ value, onChange }: { value: string[]; onChange: (value: string[]) => void }) {
    const links = value.length > 0 ? value : [''];
    const set = (index: number, link: string) => onChange(links.map((current, i) => (i === index ? link : current)));

    return (
        <div className="space-y-2">
            {links.map((link, index) => (
                <div key={index} className="flex items-center gap-2">
                    <Input type="url" inputMode="url" value={link} placeholder="https://" onChange={(e) => set(index, e.target.value)} />
                    {links.length > 1 && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            onClick={() => onChange(links.filter((_, i) => i !== index))}
                            aria-label={t('settings:profile.remove_link')}
                        >
                            <X className="size-4" />
                        </Button>
                    )}
                </div>
            ))}
            {links.length < MAX_LINKS && (
                <Button type="button" variant="outline" size="sm" onClick={() => onChange([...links, ''])}>
                    <Plus className="size-4" />
                    {t('settings:profile.add_link')}
                </Button>
            )}
        </div>
    );
}

export default function Profile() {
    const { auth, errors } = usePage<SharedData>().props;
    const user = auth.user;
    const [loading, setLoading] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        settingsBreadcrumb(),
        { title: t('settings:personal.profile'), href: '/settings/profile' },
    ];

    const fields: FieldConfig[] = [
        { name: 'name', component: 'input', label: t('common:name'), required: true },
        { name: 'email', component: 'input', type: 'email', label: t('common:email'), required: true },
        { name: 'title', component: 'input', label: t('settings:profile.title'), placeholder: t('settings:profile.title_placeholder') },
        { name: 'pronouns', component: 'input', label: t('settings:profile.pronouns'), placeholder: t('settings:profile.pronouns_placeholder') },
        {
            name: 'timezone',
            component: 'select',
            label: t('settings:profile.timezone'),
            description: t('settings:profile.timezone_hint'),
            colSpan: 2,
            searchable: true,
            searchPlaceholder: t('settings:profile.timezone_search'),
            options: timezones((user.timezone as string | null) ?? null).map((zone) => ({ label: zone.replaceAll('_', ' '), value: zone })),
        },
        { name: 'bio', component: 'textarea', label: t('settings:profile.bio'), rows: 4, colSpan: 2, placeholder: t('settings:profile.bio_placeholder') },
        {
            name: 'banner_color',
            component: 'custom',
            label: t('settings:profile.banner_color'),
            colSpan: 2,
            render: (field) => <ColorSwatches value={field.value ?? null} onChange={field.onChange} label={t('settings:profile.banner_color')} />,
        },
        {
            name: 'links',
            component: 'custom',
            label: t('settings:profile.links'),
            colSpan: 2,
            render: (field) => <LinksField value={field.value ?? []} onChange={field.onChange} />,
        },
        { name: 'avatar', component: 'file', label: t('users:avatar'), accept: 'image/*', maxSizeMb: 5, colSpan: 2 },
        {
            name: 'banner',
            component: 'file',
            label: t('settings:profile.banner'),
            description: t('settings:profile.banner_hint'),
            accept: 'image/*',
            maxSizeMb: 5,
            colSpan: 2,
        },
    ];

    const onSubmit = (data: z.infer<typeof schema>) => {
        setLoading(true);
        const links = (data.links ?? []).filter((link) => link.trim() !== '');
        const body = toFormData({
            ...data,
            avatar: fileFieldValue(data.avatar),
            banner: fileFieldValue(data.banner),
            banner_color: data.banner_color ?? '',
            links: links.length ? links : '',
        });
        router.post('/settings/profile', body, {
            preserveScroll: true,
            onFinish: () => setLoading(false),
        });
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('settings:personal.profile')}>
            <SettingsLayout>
                <Card>
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>{t('settings:profile.heading')}</CardTitle>
                            <CardDescription>{t('settings:profile.description')}</CardDescription>
                        </div>
                        <Button variant="outline" size="sm" asChild className="shrink-0">
                            <Link href={`/dashboard/people/${user.uuid}`}>
                                <ExternalLink className="size-4" />
                                {t('settings:profile.view')}
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <SchemaForm
                            schema={schema}
                            fields={fields}
                            defaultValues={{
                                name: user.name,
                                email: user.email,
                                avatar: user.avatar ?? undefined,
                                banner: (user.banner as string | null) ?? undefined,
                                title: (user.title as string | null) ?? '',
                                pronouns: (user.pronouns as string | null) ?? '',
                                timezone: (user.timezone as string | null) ?? '',
                                bio: (user.bio as string | null) ?? '',
                                banner_color: (user.banner_color as string | null) ?? null,
                                links: (user.links as string[] | null) ?? [],
                            }}
                            serverErrors={errors}
                            loading={loading}
                            onSubmit={onSubmit}
                            submitLabel={t('common:save')}
                            submitIcon={Save}
                        />
                    </CardContent>
                </Card>
            </SettingsLayout>
        </AdminLayout>
    );
}
