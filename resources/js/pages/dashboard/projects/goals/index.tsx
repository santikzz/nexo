import { useState } from "react";
import { Plus, Target } from "lucide-react";

import { AdminLayout } from "@/components/admin/admin-layout";
import { GoalCard } from "@/components/goals/goal-card";
import { GoalDetailDialog } from "@/components/goals/goal-detail-dialog";
import { GoalFormDialog } from "@/components/goals/goal-form-dialog";
import type {
  Goal,
  GoalProject,
  GoalTask,
  GoalUser,
} from "@/components/goals/types";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import type { BreadcrumbItem } from "@/types";

interface Props {
  project: GoalProject;
  goals: Goal[];
  summary: {
    active: number;
    achieved: number;
    overdue: number;
    at_risk: number;
  };
  statuses: string[];
  platforms: string[];
  metrics: string[];
  units: string[];
  assignableUsers: GoalUser[];
  projectTasks: GoalTask[];
  canManage: boolean;
}

export default function GoalsIndex({
  project,
  goals,
  summary,
  statuses,
  platforms,
  metrics,
  units,
  assignableUsers,
  projectTasks,
  canManage,
}: Props) {
  const [formOpen, setFormOpen] = useState(false);
  const [formGoal, setFormGoal] = useState<Goal | null>(null);
  const [detailUuid, setDetailUuid] = useState<string | null>(null);
  const [detailOpen, setDetailOpen] = useState(false);
  const detailGoal = goals.find((goal) => goal.uuid === detailUuid) ?? null;

  const breadcrumbs: BreadcrumbItem[] = [
    { title: t("dashboard:dashboard"), href: "/dashboard" },
    { title: t("dashboard:projects"), href: "/dashboard/projects" },
    { title: project.name, href: `/dashboard/projects/${project.uuid}` },
    {
      title: t("dashboard:goals"),
      href: `/dashboard/projects/${project.uuid}/goals`,
    },
  ];

  const openCreate = () => {
    setFormGoal(null);
    setFormOpen(true);
  };
  const openDetail = (goal: Goal) => {
    setDetailUuid(goal.uuid);
    setDetailOpen(true);
  };
  const openEdit = (goal: Goal) => {
    setDetailOpen(false);
    setFormGoal(goal);
    setFormOpen(true);
  };

  return (
    <AdminLayout
      breadcrumbs={breadcrumbs}
      title={`${project.name} / ${t("dashboard:goals")}`}
    >
      <div className="space-y-5">
        <div className="flex items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-semibold">
              {t("dashboard:goals")}{" "}
              <span className="font-normal text-muted-foreground">
                / {project.name}
              </span>
            </h1>
            <p className="text-sm text-muted-foreground">
              {t("goals:page_description")}
            </p>
          </div>
          {canManage && (
            <Button size="sm" onClick={openCreate}>
              <Plus />
              {t("goals:create")}
            </Button>
          )}
        </div>

        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <Summary label={t("goals:summary_active")} value={summary.active} />
          <Summary
            label={t("goals:summary_achieved")}
            value={summary.achieved}
          />
          <Summary
            label={t("goals:summary_at_risk")}
            value={summary.at_risk}
            warning
          />
          <Summary
            label={t("goals:summary_overdue")}
            value={summary.overdue}
            warning
          />
        </div>

        {goals.length === 0 ? (
          <div className="flex min-h-64 flex-col items-center justify-center rounded-lg border border-dashed text-center">
            <Target className="mb-3 size-9 text-muted-foreground" />
            <h2 className="font-medium">{t("goals:empty")}</h2>
            <p className="mt-1 max-w-md text-sm text-muted-foreground">
              {t("goals:empty_hint")}
            </p>
            <Button className="mt-4" size="sm" onClick={openCreate}>
              <Plus />
              {t("goals:create")}
            </Button>
          </div>
        ) : (
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {goals.map((goal) => (
              <GoalCard
                key={goal.uuid}
                goal={goal}
                project={project}
                onClick={() => openDetail(goal)}
              />
            ))}
          </div>
        )}
      </div>

      <GoalFormDialog
        open={formOpen}
        onOpenChange={setFormOpen}
        project={project}
        goal={formGoal}
        statuses={statuses}
        platforms={platforms}
        metrics={metrics}
        units={units}
        assignableUsers={assignableUsers}
        projectTasks={projectTasks}
      />
      <GoalDetailDialog
        open={detailOpen}
        onOpenChange={setDetailOpen}
        goal={detailGoal}
        project={project}
        onEdit={openEdit}
        canEdit={canManage}
      />
    </AdminLayout>
  );
}

function Summary({
  label,
  value,
  warning = false,
}: {
  label: string;
  value: number;
  warning?: boolean;
}) {
  return (
    <Card>
      <CardContent className="p-4">
        <p className="text-xs text-muted-foreground">{label}</p>
        <p
          className={`mt-1 text-2xl font-semibold ${warning && value > 0 ? "text-amber-600" : ""}`}
        >
          {value}
        </p>
      </CardContent>
    </Card>
  );
}
