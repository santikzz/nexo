import { UserAvatar } from '@/components/nebula/user-avatar';
import { formatHours } from '@/components/tasks/task-meta';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatMoney } from '@/lib/money';

export interface TimesheetRow {
    uuid: string;
    name: string;
    avatar?: string | null;
    estimated_hours: number;
    actual_hours: number;
    price_per_hour?: number | null;
    currency?: string | null;
    total_cost?: number | null;
}

interface Props {
    rows: TimesheetRow[];
    pricing: boolean;
    emptyLabel: string;
    onRowClick: (row: TimesheetRow) => void;
}

export function TimesheetTable({ rows, pricing, emptyLabel, onRowClick }: Props) {
    const colSpan = pricing ? 5 : 3;

    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>{t('timesheet:member')}</TableHead>
                    <TableHead className="text-right">{t('timesheet:estimated')}</TableHead>
                    <TableHead className="text-right">{t('timesheet:worked')}</TableHead>
                    {pricing && <TableHead className="text-right">{t('timesheet:rate')}</TableHead>}
                    {pricing && <TableHead className="text-right">{t('timesheet:cost')}</TableHead>}
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.length === 0 ? (
                    <TableRow>
                        <TableCell colSpan={colSpan} className="py-10 text-center text-sm text-muted-foreground">
                            {emptyLabel}
                        </TableCell>
                    </TableRow>
                ) : (
                    rows.map((row) => (
                        <TableRow key={row.uuid} className="cursor-pointer" onClick={() => onRowClick(row)}>
                            <TableCell>
                                <span className="flex items-center gap-3">
                                    <UserAvatar user={{ name: row.name, avatar: row.avatar ?? undefined }} />
                                    <span className="font-medium">{row.name}</span>
                                </span>
                            </TableCell>
                            <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                {formatHours(row.estimated_hours) ?? '.'}
                            </TableCell>
                            <TableCell className="text-right text-sm font-medium whitespace-nowrap">
                                {formatHours(row.actual_hours) ?? '0h'}
                            </TableCell>
                            {pricing && (
                                <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                    {row.price_per_hour != null ? formatMoney(row.price_per_hour, row.currency ?? 'USD') : '.'}
                                </TableCell>
                            )}
                            {pricing && (
                                <TableCell className="text-right text-sm font-medium whitespace-nowrap">
                                    {row.total_cost != null ? formatMoney(row.total_cost, row.currency ?? 'USD') : '.'}
                                </TableCell>
                            )}
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
