import { AdminLayout } from '@/components/admin/admin-layout';
import {
    CheckSquare,
    FileText,
    KeyRound,
    LifeBuoy,
    ListChecks,
    Sparkles,
    Timer,
    Vault as VaultIcon,
} from 'lucide-react';

const sections = [
    { id: 'tasks', key: 'tasks', icon: CheckSquare },
    { id: 'time-tracker', key: 'time_tracker', icon: Timer },
    { id: 'issues', key: 'issues', icon: ListChecks },
    { id: 'documents', key: 'documents', icon: FileText },
    { id: 'prompts', key: 'prompts', icon: Sparkles },
    { id: 'timesheet', key: 'timesheet', icon: CheckSquare },
    { id: 'vault', key: 'vault', icon: VaultIcon },
];

interface SectionProps {
    id: string;
    icon: React.ElementType;
    title: string;
    description: string;
    children: React.ReactNode;
}

function Section({ id, icon: Icon, title, description, children }: SectionProps) {
    return (
        <div id={id} className="scroll-mt-20 border rounded-lg p-6 bg-card">
            <div className="flex items-start gap-3 mb-4">
                <div className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-input text-primary">
                    <Icon className="size-5" />
                </div>
                <div>
                    <h2 className="text-xl font-semibold">{title}</h2>
                    <p className="text-sm text-muted-foreground">{description}</p>
                </div>
            </div>
            <div className="space-y-3 text-sm leading-relaxed">{children}</div>
        </div>
    );
}

function Heading({ children }: { children: React.ReactNode }) {
    return <p className="font-medium">{children}</p>;
}

function Steps({ items }: { items: string[] }) {
    return (
        <ol className="list-decimal space-y-1.5 pl-5">
            {items.map((item, i) => (
                <li key={i} className="leading-relaxed">
                    {item}
                </li>
            ))}
        </ol>
    );
}

function Bullets({ items }: { items: string[] }) {
    return (
        <ul className="list-disc space-y-1.5 pl-5">
            {items.map((item, i) => (
                <li key={i} className="leading-relaxed">
                    {item}
                </li>
            ))}
        </ul>
    );
}

function Note({ children }: { children: React.ReactNode }) {
    return (
        <p className="rounded border bg-muted px-3 py-2 text-xs text-muted-foreground">
            {children}
        </p>
    );
}

function list(key: string): string[] {
    return t(key, { returnObjects: true }) as unknown as string[];
}

export default function HelpPage() {
    const breadcrumbs = [{ title: t('help:title'), href: '/dashboard/help' }];

    return (
        <AdminLayout title={t('help:title')} breadcrumbs={breadcrumbs}>
            <div className="mx-auto flex max-w-5xl gap-8">
                <aside className="hidden w-56 shrink-0 lg:block">
                    <nav className="sticky top-6 space-y-1">
                        <p className="px-3 pb-2 text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            {t('help:toc')}
                        </p>
                        {sections.map((section) => (
                            <a
                                key={section.id}
                                href={`#${section.id}`}
                                className="block rounded-md px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                            >
                                {t(`help:${section.key}_title`)}
                            </a>
                        ))}
                    </nav>
                </aside>

                <div className="min-w-0 flex-1 space-y-6">
                    <div className="flex items-center gap-3">
                        <LifeBuoy className="size-7 text-primary" />
                        <div>
                            <h1 className="text-3xl font-bold tracking-tight">{t('help:title')}</h1>
                            <p className="text-muted-foreground">{t('help:subtitle')}</p>
                        </div>
                    </div>

                    <Section id="tasks" icon={CheckSquare} title={t('help:tasks_title')} description={t('help:tasks_desc')}>
                        <p>{t('help:tasks_intro')}</p>
                        <Heading>{t('help:tasks_create_heading')}</Heading>
                        <Steps items={list('help:tasks_steps')} />
                        <p>{t('help:tasks_outro')}</p>
                    </Section>

                    <Section id="time-tracker" icon={Timer} title={t('help:time_tracker_title')} description={t('help:time_tracker_desc')}>
                        <p>{t('help:time_tracker_intro')}</p>
                        <Steps items={list('help:time_tracker_steps')} />
                        <Note>{t('help:time_tracker_note')}</Note>
                        <p>{t('help:time_tracker_outro')}</p>
                    </Section>

                    <Section id="issues" icon={ListChecks} title={t('help:issues_title')} description={t('help:issues_desc')}>
                        <p>{t('help:issues_intro')}</p>
                        <Heading>{t('help:issues_report_heading')}</Heading>
                        <Steps items={list('help:issues_steps')} />
                        <p>{t('help:issues_outro')}</p>
                    </Section>

                    <Section id="documents" icon={FileText} title={t('help:documents_title')} description={t('help:documents_desc')}>
                        <p>{t('help:documents_intro')}</p>
                        <Bullets items={list('help:documents_kinds')} />
                        <Heading>{t('help:documents_create_heading')}</Heading>
                        <Steps items={list('help:documents_steps')} />
                        <p>{t('help:documents_outro')}</p>
                    </Section>

                    <Section id="prompts" icon={Sparkles} title={t('help:prompts_title')} description={t('help:prompts_desc')}>
                        <p>{t('help:prompts_intro')}</p>
                        <Heading>{t('help:prompts_create_heading')}</Heading>
                        <Steps items={list('help:prompts_steps')} />
                        <Note>{t('help:prompts_note')}</Note>
                    </Section>

                    <Section id="timesheet" icon={CheckSquare} title={t('help:timesheet_title')} description={t('help:timesheet_desc')}>
                        <p>{t('help:timesheet_intro')}</p>
                        <Bullets items={list('help:timesheet_points')} />
                        <p>{t('help:timesheet_outro')}</p>
                        <Note>{t('help:timesheet_note')}</Note>
                    </Section>

                    <Section id="vault" icon={VaultIcon} title={t('help:vault_title')} description={t('help:vault_desc')}>
                        <p>{t('help:vault_intro')}</p>
                        <Heading>{t('help:vault_setup_heading')}</Heading>
                        <Steps items={list('help:vault_setup_steps')} />
                        <Heading>{t('help:vault_daily_heading')}</Heading>
                        <Steps items={list('help:vault_daily_steps')} />
                        <p className="flex items-start gap-2">
                            <KeyRound className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                            <span>{t('help:vault_sharing')}</span>
                        </p>
                        <Note>{t('help:vault_note')}</Note>
                    </Section>
                </div>
            </div>
        </AdminLayout>
    );
}
