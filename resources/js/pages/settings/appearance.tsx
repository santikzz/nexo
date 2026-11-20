import { AdminLayout } from '@/components/admin/admin-layout';
import AppearanceTabs from '@/components/appearance-tabs';
import { LangToggle } from '@/components/lang-toggle';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import SettingsLayout, { settingsBreadcrumb } from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';

export default function Appearance() {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        settingsBreadcrumb(),
        { title: t('settings:personal.appearance'), href: '/settings/appearance' },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('settings:personal.appearance')}>
            <SettingsLayout>
                <Card>
                    <CardHeader>
                        <CardTitle>{t('settings:appearance.theme')}</CardTitle>
                        <CardDescription>{t('settings:appearance.theme_description')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <AppearanceTabs />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('settings:appearance.language')}</CardTitle>
                        <CardDescription>{t('settings:appearance.language_description')}</CardDescription>
                    </CardHeader>
                    <CardContent className="max-w-xs">
                        <LangToggle />
                    </CardContent>
                </Card>
            </SettingsLayout>
        </AdminLayout>
    );
}
