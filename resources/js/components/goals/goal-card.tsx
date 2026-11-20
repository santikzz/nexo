import {
  AlertTriangle,
  CalendarDays,
  CheckCircle2,
  ListTodo,
  Target,
} from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Progress } from "@/components/ui/progress";
import type { Goal, GoalProject } from "./types";

export function GoalCard({
  goal,
  project,
  onClick,
}: {
  goal: Goal;
  project: GoalProject;
  onClick: () => void;
}) {
  const metric =
    goal.metric === "custom"
      ? goal.custom_metric
      : t(`goals:metric_${goal.metric}`);

  return (
    <Card
      className="cursor-pointer transition-colors hover:border-input"
      onClick={onClick}
    >
      <CardHeader className="space-y-3">
        <div className="flex items-start justify-between gap-3">
          <CardTitle className="text-base leading-snug">{goal.name}</CardTitle>
          <Badge
            variant={
              goal.is_overdue
                ? "destructive"
                : goal.status === "achieved"
                  ? "default"
                  : "secondary"
            }
          >
            {t(`goals:status_${goal.status}`)}
          </Badge>
        </div>
        <div className="flex flex-wrap gap-2 text-xs text-muted-foreground">
          <span className="inline-flex items-center gap-1">
            <Target className="size-3.5" />
            {metric}
          </span>
          <span className="inline-flex items-center gap-1">
            <CalendarDays className="size-3.5" />
            {formatDate(goal.due_at)}
          </span>
          {goal.is_at_risk && (
            <span className="inline-flex items-center gap-1 text-amber-600">
              <AlertTriangle className="size-3.5" />
              {t("goals:at_risk")}
            </span>
          )}
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        <ProgressBlock
          label={t("goals:result_progress")}
          value={goal.result_progress}
          detail={`${formatValue(goal.current_value, goal.unit, project.currency)} / ${formatValue(goal.target_value, goal.unit, project.currency)}`}
        />
        {goal.execution_progress !== null && (
          <ProgressBlock
            label={t("goals:execution_progress")}
            value={goal.execution_progress}
            detail={t("goals:tasks_count", { count: goal.tasks.length })}
            icon={<ListTodo className="size-3.5" />}
          />
        )}
        {goal.execution_progress === null && (
          <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
            <CheckCircle2 className="size-3.5" />
            {t("goals:no_tasks_linked")}
          </p>
        )}
      </CardContent>
    </Card>
  );
}

function ProgressBlock({
  label,
  value,
  detail,
  icon,
}: {
  label: string;
  value: number;
  detail: string;
  icon?: React.ReactNode;
}) {
  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between gap-2 text-xs">
        <span className="flex items-center gap-1 text-muted-foreground">
          {icon}
          {label}
        </span>
        <span className="font-medium">{value}%</span>
      </div>
      <Progress value={value} className="h-2" />
      <p className="text-xs text-muted-foreground">{detail}</p>
    </div>
  );
}

export function formatValue(
  value: number,
  unit: string,
  currency: string,
): string {
  if (unit === "percentage") return `${value.toLocaleString()}%`;
  if (unit === "currency")
    return new Intl.NumberFormat(undefined, {
      style: "currency",
      currency,
    }).format(value);
  return value.toLocaleString();
}

function formatDate(date: string): string {
  return new Intl.DateTimeFormat(undefined, {
    day: "2-digit",
    month: "short",
    year: "numeric",
    timeZone: "UTC",
  }).format(new Date(`${date}T00:00:00Z`));
}
