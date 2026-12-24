import { BarChart3 } from 'lucide-react';
import { useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { type BrandProfile, BrandProfileCard } from '@/components/marketing/brand-profile-card';
import { MetricsSummary } from '@/components/marketing/metrics-summary';
import { PostsCard } from '@/components/marketing/posts-card';
import { PublicationsCard } from '@/components/marketing/publications-card';
import { SocialAccountsCard } from '@/components/marketing/social-accounts-card';
import type { LinkedInState, MetaState, MetricsSummary as Summary, Publication, SocialAccount, SocialPost } from '@/components/marketing/types';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { BreadcrumbItem } from '@/types';

interface Props {
    project: { uuid: string; name: string };
    profile: BrandProfile | null;
    canView: boolean;
    canManage: boolean;
    canApprove: boolean;
    publications: Publication[];
    clients: { id: number; name: string }[];
    accounts: SocialAccount[];
    availableAccounts: SocialAccount[];
    meta: MetaState;
    linkedin: LinkedInState;
    summary: Summary | null;
    posts: SocialPost[];
}

const TABS = ['posts', 'publish', 'accounts', 'profile'] as const;
type Tab = (typeof TABS)[number];

// the open tab lives in ?tab= so a reload or a redirect back keeps it
const initialTab = (hasPosts: boolean, pendingApprovals: boolean): Tab => {
    const fromUrl = new URLSearchParams(window.location.search).get('tab');
    if (TABS.includes(fromUrl as Tab)) return fromUrl as Tab;
    if (pendingApprovals) return 'publish';
    return hasPosts ? 'posts' : 'accounts';
};

export default function MarketingIndex(props: Props) {
    const { project, profile, canView, canManage, canApprove, publications, clients, accounts, availableAccounts, meta, linkedin, summary, posts } =
        props;
    const pendingApprovals = canApprove && !canManage && publications.some((publication) => publication.status === 'pending_approval');
    const [tab, setTab] = useState<Tab>(() => initialTab(posts.length > 0, pendingApprovals));
    const base = `/dashboard/projects/${project.uuid}`;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:projects'), href: '/dashboard/projects' },
        { title: project.name, href: base },
        { title: t('dashboard:marketing'), href: `${base}/marketing` },
    ];

    const changeTab = (value: string) => {
        setTab(value as Tab);
        const url = new URL(window.location.href);
        url.searchParams.set('tab', value);
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={`${project.name} / ${t('dashboard:marketing')}`}>
            <div className="space-y-5">
                <div>
                    <h1 className="text-xl font-semibold">
                        {t('dashboard:marketing')} <span className="font-normal text-muted-foreground">/ {project.name}</span>
                    </h1>
                    <p className="text-sm text-muted-foreground">{t('marketing:page_description')}</p>
                </div>

                {!canView && (
                    <PublicationsCard
                        projectUuid={project.uuid}
                        publications={publications}
                        canManage={false}
                        canApprove={canApprove}
                        canPublish={false}
                    />
                )}

                {canView &&
                    (summary ? (
                        <MetricsSummary summary={summary} />
                    ) : (
                        <div className="flex items-center gap-3 rounded-lg border border-dashed px-4 py-3">
                            <BarChart3 className="size-5 shrink-0 text-muted-foreground" />
                            <div className="text-sm">
                                <span className="font-medium">{t('marketing:analytics_empty')}</span>{' '}
                                <span className="text-muted-foreground">{t('marketing:analytics_empty_hint')}</span>
                            </div>
                        </div>
                    ))}

                {canView && (
                    <Tabs value={tab} onValueChange={changeTab}>
                        <TabsList>
                            <TabsTrigger value="posts">
                                {t('marketing:posts_title')}
                                {posts.length > 0 && <span className="text-muted-foreground tabular-nums">{posts.length}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="publish">
                                {t('marketing:publications_title')}
                                {publications.length > 0 && <span className="text-muted-foreground tabular-nums">{publications.length}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="accounts">
                                {t('marketing:accounts_title')}
                                {accounts.length > 0 && <span className="text-muted-foreground tabular-nums">{accounts.length}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="profile">{t('marketing:profile_title')}</TabsTrigger>
                        </TabsList>

                        <TabsContent value="posts" className="mt-4">
                            {posts.length > 0 ? (
                                <PostsCard posts={posts} />
                            ) : (
                                <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                                    {t('marketing:posts_none')}
                                </p>
                            )}
                        </TabsContent>

                        <TabsContent value="publish" className="mt-4">
                            <PublicationsCard
                                projectUuid={project.uuid}
                                publications={publications}
                                canManage={canManage}
                                canApprove={canApprove}
                                canPublish={accounts.some((account) => account.linked)}
                                clients={clients}
                            />
                        </TabsContent>

                        <TabsContent value="accounts" className="mt-4">
                            <SocialAccountsCard
                                projectUuid={project.uuid}
                                accounts={accounts}
                                availableAccounts={availableAccounts}
                                meta={meta}
                                linkedin={linkedin}
                                canManage={canManage}
                            />
                        </TabsContent>

                        <TabsContent value="profile" className="mt-4">
                            {profile && <BrandProfileCard projectUuid={project.uuid} profile={profile} canManage={canManage} />}
                        </TabsContent>
                    </Tabs>
                )}
            </div>
        </AdminLayout>
    );
}
