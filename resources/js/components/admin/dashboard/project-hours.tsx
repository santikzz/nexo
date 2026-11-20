import { Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import { formatHours, formatMinutes } from '@/components/tasks/task-meta';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

export interface ProjectHours {
    uuid: string;
    name: string;
    color: string;
    estimated_hours: number;
    worked_minutes: number;
}

const MIN_WORKED_MINUTES = 60;

export function ProjectHours({ projects }: { projects: ProjectHours[] }) {
    const [showAll, setShowAll] = useState(false);

    const visible = useMemo(
        () => (showAll ? projects : projects.filter((p) => p.worked_minutes >= MIN_WORKED_MINUTES)),
        [projects, showAll],
    );

    return (
        <Card className="flex h-full flex-col gap-0 p-0">
            <CardHeader className="flex flex-row items-start justify-between gap-4 border-b p-5">
                <div className="space-y-1.5">
                    <CardTitle>{t('home:project_hours')}</CardTitle>
                    <CardDescription>{t('home:project_hours_hint')}</CardDescription>
                </div>
                <div className="flex items-center gap-2 whitespace-nowrap">
                    <Switch id="project-hours-show-all" checked={showAll} onCheckedChange={setShowAll} />
                    <Label htmlFor="project-hours-show-all" className="text-sm text-muted-foreground">
                        {t('home:show_all')}
                    </Label>
                </div>
            </CardHeader>
            <CardContent className="flex h-72 flex-col overflow-y-auto p-0">
                {visible.length === 0 ? (
                    <div className="flex flex-1 items-center justify-center text-sm text-muted-foreground">
                        {t('home:no_projects')}
                    </div>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('dashboard:projects')}</TableHead>
                                <TableHead className="text-right">{t('home:estimated')}</TableHead>
                                <TableHead className="text-right">{t('home:worked')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {visible.map((project) => (
                                <TableRow key={project.uuid} className="cursor-pointer">
                                    <TableCell className="font-medium">
                                        <Link
                                            href={`/dashboard/projects/${project.uuid}`}
                                            className="flex items-center gap-2"
                                        >
                                            <span className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: project.color }} />
                                            {project.name}
                                        </Link>
                                    </TableCell>
                                    <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                        {formatHours(project.estimated_hours) ?? '-'}
                                    </TableCell>
                                    <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                        {formatMinutes(project.worked_minutes) ?? '-'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </CardContent>
        </Card>
    );
}
