import { AdminLayout } from '@/components/admin/admin-layout';
import { AdminSettingsLayout, adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Form, FormControl, FormDescription, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { ButtonLoader } from '@/components/nebula/button-loader';
import { type BreadcrumbItem } from '@/types';
import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { z } from 'zod';

interface Props {
    settings: {
        auto_archive_tasks_after: number;
    };
}

const formSchema = z.object({
    auto_archive_tasks_after: z.number().int().min(1).max(3650),
});

type FormValues = z.infer<typeof formSchema>;

export default function GeneralSettings({ settings }: Props) {
    const [isSubmitting, setIsSubmitting] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('admin:tabs.general'), href: '/dashboard/admin/general' },
    ];

    const form = useForm<FormValues>({
        resolver: zodResolver(formSchema),
        defaultValues: {
            auto_archive_tasks_after: settings.auto_archive_tasks_after ?? 30,
        },
    });

    const onSubmit = (values: FormValues) => {
        setIsSubmitting(true);
        router.post('/dashboard/admin/general', values, {
            preserveScroll: true,
            onFinish: () => setIsSubmitting(false),
        });
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('admin:tabs.general')}>
            <AdminSettingsLayout activeTab="general">
                <Card className="max-w-2xl">
                    <CardHeader>
                        <CardTitle>{t('settings:general.title')}</CardTitle>
                        <CardDescription>{t('settings:general.description')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form {...form}>
                            <form onSubmit={form.handleSubmit(onSubmit)} className="space-y-6">
                                <FormField
                                    control={form.control}
                                    name="auto_archive_tasks_after"
                                    render={({ field }) => (
                                        <FormItem>
                                            <FormLabel>{t('settings:auto_archive_tasks_after')}</FormLabel>
                                            <FormControl>
                                                <Input
                                                    type="number"
                                                    min={1}
                                                    max={3650}
                                                    className="max-w-40"
                                                    name={field.name}
                                                    ref={field.ref}
                                                    onBlur={field.onBlur}
                                                    value={Number.isNaN(field.value) ? '' : field.value}
                                                    onChange={(e) => field.onChange(e.target.valueAsNumber)}
                                                />
                                            </FormControl>
                                            <FormDescription>{t('settings:auto_archive_tasks_after_hint')}</FormDescription>
                                            <FormMessage />
                                        </FormItem>
                                    )}
                                />

                                <div className="flex justify-end border-t pt-4">
                                    <ButtonLoader type="submit" disabled={!form.formState.isDirty} loading={isSubmitting}>
                                        {t('common:save_changes')}
                                    </ButtonLoader>
                                </div>
                            </form>
                        </Form>
                    </CardContent>
                </Card>
            </AdminSettingsLayout>
        </AdminLayout>
    );
}
