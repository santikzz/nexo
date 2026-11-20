import { router } from '@inertiajs/react';
import { Save, ShieldCheck } from 'lucide-react';
import { useState } from 'react';

import { PermissionEditor } from '@/components/admin/permission-editor';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';

interface Props {
    userUuid: string;
    value: string[] | null;
    catalog: string[];
    // what the user's roles grant for features
    defaults: string[];
}

// admin override of the global features (timesheet, calendar, vault...) one user can open
export function FeaturePermissionsCard({ userUuid, value, catalog, defaults }: Props) {
    const [draft, setDraft] = useState<string[] | null>(value);
    const [saving, setSaving] = useState(false);

    const save = () => {
        setSaving(true);
        router.put(`/dashboard/users/${userUuid}/permissions`, { permissions: draft }, {
            preserveScroll: true,
            onFinish: () => setSaving(false),
        });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <ShieldCheck className="size-4" />
                    {t('permissions:feature_title')}
                </CardTitle>
                <CardDescription>{t('permissions:feature_description')}</CardDescription>
            </CardHeader>
            <CardContent>
                <PermissionEditor catalog={catalog} defaults={defaults} value={draft} onChange={setDraft} disabled={saving} />
            </CardContent>
            <CardFooter className="justify-end">
                <Button onClick={save} disabled={saving}>
                    <Save className="size-4" />
                    {t('common:save')}
                </Button>
            </CardFooter>
        </Card>
    );
}
