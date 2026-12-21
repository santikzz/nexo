import { router } from '@inertiajs/react';
import { format } from 'date-fns';
import { CalendarClock, Send, ShieldCheck } from 'lucide-react';
import { useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { MediaPicker } from '@/components/marketing/composer/media-picker';
import { PublicationPreview } from '@/components/marketing/composer/publication-preview';
import { type Publication, type PublicationMedia, type PublicationType, type SocialAccount, PROVIDER_LABELS } from '@/components/marketing/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { BreadcrumbItem } from '@/types';

interface Props {
    project: { uuid: string; name: string };
    accounts: SocialAccount[];
    publication: Publication | null;
}

const TYPES: PublicationType[] = ['post', 'reel', 'story', 'document'];

const CAPTION_MAX = 2200;

// how many files each type takes
const MAX_MEDIA: Record<PublicationType, number> = {
    post: 10,
    reel: 1,
    story: 1,
    document: 1,
};

const TITLE_MAX = 200;

// the files each type keeps when switching to it
const KEEPS: Record<PublicationType, (item: PublicationMedia) => boolean> = {
    post: (item) => item.type !== 'document',
    reel: (item) => item.type === 'video',
    story: (item) => item.type !== 'document',
    document: (item) => item.type === 'document',
};

// stories only exist on instagram here, documents only on linkedin
const SELECTABLE: Partial<Record<PublicationType, SocialAccount['provider']>> = {
    story: 'instagram',
    document: 'linkedin',
};

// datetime-local wants local "yyyy-MM-ddTHH:mm"; the server gets an ISO instant
const toLocalInput = (iso: string | null) => (iso ? format(new Date(iso), "yyyy-MM-dd'T'HH:mm") : '');

export default function PublicationForm({ project, accounts, publication }: Props) {
    const base = `/dashboard/projects/${project.uuid}/marketing`;

    const [type, setType] = useState<PublicationType>(publication?.type ?? 'post');
    const [selected, setSelected] = useState<number[]>(
        publication?.targets.map((target) => target.account_id) ??
            accounts.filter((account) => account.provider === 'instagram').map((account) => account.id),
    );
    const [media, setMedia] = useState<PublicationMedia[]>(publication?.media ?? []);
    const [caption, setCaption] = useState(publication?.caption ?? '');
    const [schedule, setSchedule] = useState<'now' | 'later'>(publication?.scheduled_at ? 'later' : 'now');
    const [scheduledAt, setScheduledAt] = useState(toLocalInput(publication?.scheduled_at ?? null));
    const [requiresApproval, setRequiresApproval] = useState(publication?.requires_approval ?? false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:projects'), href: '/dashboard/projects' },
        { title: project.name, href: `/dashboard/projects/${project.uuid}` },
        { title: t('dashboard:marketing'), href: `${base}?tab=publish` },
        {
            title: publication ? t('marketing:publication_edit') : t('marketing:publication_new'),
            href: '#',
        },
    ];

    const selectable = (account: SocialAccount) => !SELECTABLE[type] || account.provider === SELECTABLE[type];
    const targets = selected.filter((id) => accounts.some((account) => account.id === id && selectable(account)));
    const previewAccount =
        accounts.find((account) => targets.includes(account.id) && account.provider === 'instagram') ??
        accounts.find((account) => targets.includes(account.id)) ??
        null;

    const changeType = (value: PublicationType) => {
        setType(value);
        // keep only what the new type accepts
        setMedia((current) => current.filter(KEEPS[value]).slice(0, MAX_MEDIA[value]));
    };

    const toggleAccount = (id: number, on: boolean) => setSelected((current) => (on ? [...current, id] : current.filter((item) => item !== id)));

    const submit = () => {
        const data = {
            type,
            accounts: targets,
            media: media.map(({ path, type: kind, title }) => ({ path, type: kind, ...(kind === 'document' ? { title } : {}) })),
            caption: type === 'story' ? null : caption,
            scheduled_at: schedule === 'later' && scheduledAt ? new Date(scheduledAt).toISOString() : null,
            requires_approval: requiresApproval,
        };

        const options = {
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onError: (bag: Record<string, string>) => setErrors(bag),
        };

        if (publication) {
            router.put(`${base}/publications/${publication.uuid}`, data, options);
        } else {
            router.post(`${base}/publications`, data, options);
        }
    };

    const mediaError = errors.media ?? Object.entries(errors).find(([key]) => key.startsWith('media.'))?.[1];
    const submitLabel = requiresApproval
        ? 'marketing:composer_send_for_approval'
        : schedule === 'later'
          ? 'marketing:composer_schedule'
          : 'marketing:composer_publish_now';

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('marketing:publication_new')}>
            <div className="space-y-5">
                <div>
                    <h1 className="text-xl font-semibold">
                        {publication ? t('marketing:publication_edit') : t('marketing:publication_new')}{' '}
                        <span className="font-normal text-muted-foreground">/ {project.name}</span>
                    </h1>
                    <p className="text-sm text-muted-foreground">{t('marketing:composer_description')}</p>
                </div>

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="space-y-5">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">{t('marketing:composer_what')}</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <ToggleGroup
                                    type="single"
                                    variant="outline"
                                    value={type}
                                    onValueChange={(value) => value && changeType(value as PublicationType)}
                                >
                                    {TYPES.map((value) => (
                                        <ToggleGroupItem key={value} value={value} className="px-4">
                                            {t(`marketing:publication_type_${value}`)}
                                        </ToggleGroupItem>
                                    ))}
                                </ToggleGroup>

                                <div className="space-y-2">
                                    <Label>{t('marketing:composer_accounts')}</Label>
                                    <div className="flex flex-wrap gap-2">
                                        {accounts.map((account) => {
                                            const disabled = !selectable(account);
                                            return (
                                                <label
                                                    key={account.id}
                                                    className={`flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm ${disabled ? 'cursor-not-allowed opacity-50' : ''}`}
                                                >
                                                    <Checkbox
                                                        checked={targets.includes(account.id)}
                                                        disabled={disabled}
                                                        onCheckedChange={(on) => toggleAccount(account.id, on === true)}
                                                    />
                                                    <span>
                                                        {PROVIDER_LABELS[account.provider]} ·{' '}
                                                        {account.username ? `@${account.username}` : account.name}
                                                    </span>
                                                </label>
                                            );
                                        })}
                                    </div>
                                    {type === 'story' && (
                                        <p className="text-xs text-muted-foreground">{t('marketing:composer_story_instagram_only')}</p>
                                    )}
                                    {type === 'document' && (
                                        <p className="text-xs text-muted-foreground">{t('marketing:composer_document_linkedin_only')}</p>
                                    )}
                                    {errors.accounts && <p className="text-sm text-destructive">{t(errors.accounts)}</p>}
                                </div>

                                <div className="space-y-2">
                                    <Label>{t('marketing:composer_media')}</Label>
                                    <MediaPicker
                                        projectUuid={project.uuid}
                                        value={media}
                                        onChange={setMedia}
                                        max={MAX_MEDIA[type]}
                                        kind={type === 'reel' ? 'video' : type === 'document' ? 'document' : 'any'}
                                    />
                                    {mediaError && <p className="text-sm text-destructive">{t(mediaError)}</p>}
                                </div>

                                {type === 'document' && media[0] && (
                                    <div className="space-y-2">
                                        <Label htmlFor="document-title">{t('marketing:composer_document_title')}</Label>
                                        <Input
                                            id="document-title"
                                            value={media[0].title ?? ''}
                                            maxLength={TITLE_MAX}
                                            onChange={(event) => setMedia([{ ...media[0], title: event.target.value }])}
                                        />
                                    </div>
                                )}

                                {type !== 'story' && (
                                    <div className="space-y-2">
                                        <div className="flex items-center justify-between">
                                            <Label htmlFor="caption">{t('marketing:composer_caption')}</Label>
                                            <span
                                                className={`text-xs tabular-nums ${caption.length > CAPTION_MAX ? 'text-destructive' : 'text-muted-foreground'}`}
                                            >
                                                {caption.length}/{CAPTION_MAX}
                                            </span>
                                        </div>
                                        <Textarea
                                            id="caption"
                                            rows={6}
                                            value={caption}
                                            onChange={(event) => setCaption(event.target.value)}
                                            placeholder={t('marketing:composer_caption_placeholder')}
                                        />
                                        {errors.caption && <p className="text-sm text-destructive">{t(errors.caption)}</p>}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">{t('marketing:composer_when')}</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <div className="flex flex-wrap items-center gap-3">
                                    <ToggleGroup
                                        type="single"
                                        variant="outline"
                                        value={schedule}
                                        onValueChange={(value) => value && setSchedule(value as 'now' | 'later')}
                                    >
                                        <ToggleGroupItem value="now" className="px-4">
                                            <Send className="size-4" />
                                            {t('marketing:composer_now')}
                                        </ToggleGroupItem>
                                        <ToggleGroupItem value="later" className="px-4">
                                            <CalendarClock className="size-4" />
                                            {t('marketing:composer_later')}
                                        </ToggleGroupItem>
                                    </ToggleGroup>
                                    {schedule === 'later' && (
                                        <Input
                                            type="datetime-local"
                                            className="w-56"
                                            value={scheduledAt}
                                            min={format(new Date(), "yyyy-MM-dd'T'HH:mm")}
                                            onChange={(event) => setScheduledAt(event.target.value)}
                                        />
                                    )}
                                </div>
                                {errors.scheduled_at && <p className="text-sm text-destructive">{t('marketing:composer_date_future')}</p>}

                                <label className="flex cursor-pointer items-start gap-3 rounded-md border p-3">
                                    <Switch checked={requiresApproval} onCheckedChange={setRequiresApproval} className="mt-0.5" />
                                    <span className="space-y-0.5">
                                        <span className="flex items-center gap-1.5 text-sm font-medium">
                                            <ShieldCheck className="size-4" />
                                            {t('marketing:composer_requires_approval')}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">{t('marketing:composer_requires_approval_hint')}</span>
                                    </span>
                                </label>
                            </CardContent>
                        </Card>

                        <div className="flex justify-end gap-2">
                            <Button variant="outline" onClick={() => router.visit(`${base}?tab=publish`)}>
                                {t('common:cancel')}
                            </Button>
                            <Button onClick={submit} disabled={saving || targets.length === 0 || (schedule === 'later' && !scheduledAt)}>
                                {t(submitLabel)}
                            </Button>
                        </div>
                    </div>

                    <div className="lg:sticky lg:top-4 lg:self-start">
                        <p className="mb-2 text-sm font-medium text-muted-foreground">{t('marketing:composer_preview')}</p>
                        <PublicationPreview type={type} media={media} caption={caption} account={previewAccount} />
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
