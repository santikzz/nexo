import { router, useForm } from "@inertiajs/react";
import { Edit, Plus, Trash2 } from "lucide-react";

import { ConfirmDeleteSimpleDialog } from "@/components/nebula/confirm-delete-simple";
import { ButtonLoader } from "@/components/nebula/button-loader";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Progress } from "@/components/ui/progress";
import { Separator } from "@/components/ui/separator";
import { Textarea } from "@/components/ui/textarea";
import { formatValue } from "./goal-card";
import type { Goal, GoalProject } from "./types";

interface Props {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  goal: Goal | null;
  project: GoalProject;
  onEdit: (goal: Goal) => void;
  canEdit?: boolean;
}

export function GoalDetailDialog({
  open,
  onOpenChange,
  goal,
  project,
  onEdit,
  canEdit = true,
}: Props) {
  const measurement = useForm({ value: "", note: "" });
  if (!goal) return null;

  const addMeasurement = (event: React.FormEvent) => {
    event.preventDefault();
    measurement.post(
      `/dashboard/projects/${project.uuid}/goals/${goal.uuid}/measurements`,
      {
        preserveScroll: true,
        onSuccess: () => measurement.reset(),
      },
    );
  };

  const remove = () => {
    router.delete(`/dashboard/projects/${project.uuid}/goals/${goal.uuid}`, {
      preserveScroll: true,
      onSuccess: () => onOpenChange(false),
    });
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <div className="flex items-start justify-between gap-4 pr-7">
            <div>
              <DialogTitle>{goal.name}</DialogTitle>
              <DialogDescription>
                {goal.description || t("goals:no_description")}
              </DialogDescription>
            </div>
            <Badge variant={goal.is_overdue ? "destructive" : "secondary"}>
              {t(`goals:status_${goal.status}`)}
            </Badge>
          </div>
        </DialogHeader>

        <div className="grid gap-5 sm:grid-cols-2">
          <ProgressDetail
            label={t("goals:result_progress")}
            value={goal.result_progress}
          >
            {formatValue(goal.current_value, goal.unit, project.currency)} /{" "}
            {formatValue(goal.target_value, goal.unit, project.currency)}
          </ProgressDetail>
          {goal.execution_progress !== null ? (
            <ProgressDetail
              label={t("goals:execution_progress")}
              value={goal.execution_progress}
            >
              {t("goals:tasks_count", { count: goal.tasks.length })}
            </ProgressDetail>
          ) : (
            <div className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
              {t("goals:no_tasks_linked_detail")}
            </div>
          )}
        </div>

        <div className="grid gap-3 text-sm sm:grid-cols-3">
          <Meta
            label={t("goals:period")}
            value={`${goal.starts_at} — ${goal.due_at}`}
          />
          <Meta
            label={t("goals:assignee")}
            value={goal.assignee?.name ?? t("goals:unassigned")}
          />
          <Meta
            label={t("goals:platform")}
            value={
              goal.platform
                ? t(`goals:platform_${goal.platform}`)
                : t("goals:no_platform")
            }
          />
        </div>

        {goal.tasks.length > 0 && (
          <section className="space-y-2">
            <h3 className="text-sm font-medium">{t("goals:related_tasks")}</h3>
            <div className="space-y-1">
              {goal.tasks.map((task) => (
                <a
                  key={task.id}
                  href={`/dashboard/projects/${project.uuid}/tasks?task=${task.uuid}`}
                  className="block rounded-md border px-3 py-2 text-sm hover:bg-muted"
                >
                  <span className="text-muted-foreground">#{task.ref}</span>{" "}
                  {task.title}
                </a>
              ))}
            </div>
          </section>
        )}

        <Separator />
        <form
          onSubmit={addMeasurement}
          className="space-y-3 rounded-lg bg-muted p-4"
        >
          <h3 className="font-medium">{t("goals:record_progress")}</h3>
          <div className="grid gap-3 sm:grid-cols-[180px_1fr]">
            <div className="space-y-2">
              <Label>{t("goals:new_value")}</Label>
              <Input
                type="number"
                step="0.01"
                value={measurement.data.value}
                onChange={(event) =>
                  measurement.setData("value", event.target.value)
                }
              />
              {measurement.errors.value && (
                <p className="text-xs text-destructive">
                  {measurement.errors.value}
                </p>
              )}
            </div>
            <div className="space-y-2">
              <Label>{t("goals:note")}</Label>
              <Textarea
                rows={2}
                value={measurement.data.note}
                onChange={(event) =>
                  measurement.setData("note", event.target.value)
                }
              />
            </div>
          </div>
          <ButtonLoader
            type="submit"
            size="sm"
            loading={measurement.processing}
            icon={Plus}
          >
            {t("goals:add_measurement")}
          </ButtonLoader>
        </form>

        <section className="space-y-3">
          <h3 className="text-sm font-medium">{t("goals:history")}</h3>
          {goal.measurements.length === 0 ? (
            <p className="text-sm text-muted-foreground">
              {t("goals:no_measurements")}
            </p>
          ) : (
            goal.measurements.map((item) => (
              <div
                key={item.id}
                className="flex items-start justify-between gap-4 border-b pb-3 text-sm last:border-0"
              >
                <div>
                  <p className="font-medium">
                    {formatValue(item.value, goal.unit, project.currency)}
                  </p>
                  {item.note && (
                    <p className="text-muted-foreground">{item.note}</p>
                  )}
                </div>
                <div className="text-right text-xs text-muted-foreground">
                  <p>{item.recorder?.name ?? "—"}</p>
                  <p>{new Date(item.recorded_at).toLocaleString()}</p>
                </div>
              </div>
            ))
          )}
        </section>

        {canEdit && (
          <div className="flex justify-between gap-2">
            <ConfirmDeleteSimpleDialog
              onConfirm={remove}
              title={t("goals:delete_title")}
              description={t("goals:delete_description")}
            >
              <Button variant="ghost" size="sm" className="text-destructive">
                <Trash2 />
                {t("common:delete")}
              </Button>
            </ConfirmDeleteSimpleDialog>
            <Button size="sm" onClick={() => onEdit(goal)}>
              <Edit />
              {t("common:edit")}
            </Button>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

function ProgressDetail({
  label,
  value,
  children,
}: {
  label: string;
  value: number;
  children: React.ReactNode;
}) {
  return (
    <div className="space-y-2 rounded-lg border p-4">
      <div className="flex justify-between text-sm">
        <span>{label}</span>
        <strong>{value}%</strong>
      </div>
      <Progress value={value} className="h-2" />
      <p className="text-xs text-muted-foreground">{children}</p>
    </div>
  );
}

function Meta({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="font-medium">{value}</p>
    </div>
  );
}
