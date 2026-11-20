import { ColumnDef } from '@tanstack/react-table';
import { format, formatDistanceToNow } from 'date-fns';

import { AdminLayout } from '@/components/admin/admin-layout';
import { AdminSettingsLayout, adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { roleLabel } from '@/components/admin/role-badge';
import { DataTable } from '@/components/data-table/data-table';
import { accessLabel } from '@/components/documents/document-access';
import type { DocumentPermission } from '@/components/documents/types';
import type { BreadcrumbItem } from '@/types';
import type { PaginatedData, TableFilters } from '@/types/pagination';

type Changes = Record<string, unknown> | null;

interface AuditEntry {
    id: number;
    action: string;
    actor: string | null;
    subject: string | null;
    changes: Changes;
    ip: string | null;
    created_at: string;
}

interface Props {
    logs: PaginatedData<AuditEntry>;
    filters: TableFilters;
    categories: string[];
}

const ACCESS_LEVELS = ['read', 'write', 'none'];

// a permission, a role or an access level, in words
function label(value: unknown): string {
    const text = String(value);
    if (ACCESS_LEVELS.includes(text)) return accessLabel(text as DocumentPermission);
    const permission = text.replace(/^project:/, '');
    return t(`permissions:${permission}`, { defaultValue: roleLabel(permission) });
}

const asList = (value: unknown): string[] => (Array.isArray(value) ? value.map(String) : []);

function Diff({ added, removed }: { added: string[]; removed: string[] }) {
    return (
        <span className="flex flex-wrap gap-x-3 gap-y-1">
            {added.map((item) => (
                <span key={`+${item}`} className="text-success">
                    + {label(item)}
                </span>
            ))}
            {removed.map((item) => (
                <span key={`-${item}`} className="text-danger">
                    − {label(item)}
                </span>
            ))}
        </span>
    );
}

// the change in plain words: added / removed items, level changes, who it was about
function Details({ changes }: { changes: Changes }) {
    if (!changes) return <span className="text-muted-foreground">-</span>;

    const { before, after, added, removed, user, permission, transferred_to: heir, ...rest } = changes;
    const parts: React.ReactNode[] = [];

    if (user) parts.push(<span key="user">{String(user)}{permission ? ` · ${label(permission)}` : ''}</span>);
    if (heir) parts.push(<span key="heir">{t('audit:transferred_to', { name: String(heir) })}</span>);
    if (added !== undefined || removed !== undefined) parts.push(<Diff key="members" added={asList(added)} removed={asList(removed)} />);

    if (before !== undefined || after !== undefined) {
        const isLevels = (before && typeof before === 'object' && !Array.isArray(before)) || (after && typeof after === 'object' && !Array.isArray(after));

        if (isLevels) {
            const from = (before ?? {}) as Record<string, string>;
            const to = (after ?? {}) as Record<string, string>;
            parts.push(
                <span key="levels" className="flex flex-wrap gap-x-3">
                    {Object.keys(to).map((key) => (
                        <span key={key}>
                            {t(`audit:part_${key}`, { defaultValue: key })}: {from[key] ? `${label(from[key])} → ` : ''}
                            {label(to[key])}
                        </span>
                    ))}
                </span>,
            );
        } else if (before === null || after === null) {
            // a per-user override: null means "what the roles grant"
            parts.push(
                <span key="override">{after === null ? t('audit:back_to_roles') : <Diff added={asList(after)} removed={[]} />}</span>,
            );
        } else {
            const from = asList(before);
            const to = asList(after);
            parts.push(<Diff key="diff" added={to.filter((item) => !from.includes(item))} removed={from.filter((item) => !to.includes(item))} />);
        }
    }

    Object.entries(rest).forEach(([key, value]) => {
        const shown = Array.isArray(value)
            ? value.map(label).join(', ')
            : typeof value === 'boolean'
              ? value ? t('audit:yes') : t('audit:no')
              : value === 'never'
                ? t('audit:never')
                : String(value);
        parts.push(
            <span key={key} className="text-muted-foreground">
                {t(`audit:field_${key}`, { defaultValue: key })}: {shown || '-'}
            </span>,
        );
    });

    return <span className="flex flex-col gap-1">{parts}</span>;
}

export default function AuditLogPage({ logs, filters, categories }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('admin:tabs.audit'), href: '/dashboard/admin/audit' },
    ];

    const columns: ColumnDef<AuditEntry>[] = [
        {
            accessorKey: 'created_at',
            header: t('audit:when'),
            enableSorting: false,
            cell: ({ row }) => (
                <span className="whitespace-nowrap text-muted-foreground tabular-nums" title={format(new Date(row.original.created_at), 'PPpp')}>
                    {formatDistanceToNow(new Date(row.original.created_at), { addSuffix: true })}
                </span>
            ),
        },
        {
            accessorKey: 'actor',
            header: t('audit:who'),
            enableSorting: false,
            cell: ({ row }) => <span className="font-medium whitespace-nowrap">{row.original.actor ?? t('audit:system')}</span>,
        },
        {
            accessorKey: 'action',
            header: t('audit:what'),
            enableSorting: false,
            cell: ({ row }) => (
                <span>
                    {t(`audit:actions.${row.original.action}`, { defaultValue: row.original.action })}
                    {row.original.subject && (
                        <span className="font-medium"> {row.original.action.startsWith('role.') ? roleLabel(row.original.subject) : row.original.subject}</span>
                    )}
                </span>
            ),
        },
        {
            id: 'details',
            header: t('audit:details'),
            enableSorting: false,
            cell: ({ row }) => <Details changes={row.original.changes} />,
        },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('admin:tabs.audit')}>
            <AdminSettingsLayout activeTab="audit">
                <div className="space-y-4">
                    <div>
                        <h2 className="text-lg font-semibold">{t('admin:tabs.audit')}</h2>
                        <p className="max-w-2xl text-sm text-muted-foreground">{t('audit:description')}</p>
                    </div>
                    <DataTable
                        data={logs}
                        columns={columns}
                        filters={filters}
                        searchPlaceholder={t('audit:search_placeholder')}
                        filterOptions={[
                            {
                                key: 'category',
                                label: t('audit:category'),
                                options: categories.map((category) => ({ value: category, label: t(`audit:categories.${category}`) })),
                            },
                        ]}
                    />
                </div>
            </AdminSettingsLayout>
        </AdminLayout>
    );
}
