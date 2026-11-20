import { useForm } from "@inertiajs/react";
import { Plus } from "lucide-react";
import { useEffect } from "react";

import { ButtonLoader } from "@/components/nebula/button-loader";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { ScrollArea } from "@/components/ui/scroll-area";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import type { Goal, GoalProject, GoalTask, GoalUser } from "./types";

const NONE = "none";

interface Props {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  project: GoalProject;
  goal: Goal | null;
  statuses: string[];
  platforms: string[];
  metrics: string[];
  units: string[];
  assignableUsers: GoalUser[];
  projectTasks: GoalTask[];
}

interface GoalForm {
  name: string;
  description: string;
  platform: string;
  metric: string;
  custom_metric: string;
  unit: string;
  initial_value: string;
  target_value: string;
  starts_at: string;
  due_at: string;
  status: string;
  assigned_to: string;
  task_ids: number[];
}

const emptyForm = (statuses: string[]): GoalForm => ({
  name: "",
  description: "",
  platform: NONE,
  metric: "reach",
  custom_metric: "",
  unit: "number",
  initial_value: "0",
  target_value: "",
  starts_at: new Date().toISOString().slice(0, 10),
  due_at: "",
  status: statuses.includes("active") ? "active" : (statuses[0] ?? "draft"),
  assigned_to: NONE,
  task_ids: [],
});

export function GoalFormDialog({
  open,
  onOpenChange,
  project,
  goal,
  statuses,
  platforms,
  metrics,
  units,
  assignableUsers,
  projectTasks,
}: Props) {
  const isEdit = !!goal;
  const {
    data,
    setData,
    errors,
    processing,
    transform,
    post,
    put,
    reset,
    clearErrors,
  } = useForm<GoalForm>(emptyForm(statuses));

  useEffect(() => {
    if (!open) return;
    clearErrors();
    if (goal) {
      setData({
        name: goal.name,
        description: goal.description ?? "",
        platform: goal.platform ?? NONE,
        metric: goal.metric,
        custom_metric: goal.custom_metric ?? "",
        unit: goal.unit,
        initial_value: String(goal.initial_value),
        target_value: String(goal.target_value),
        starts_at: goal.starts_at,
        due_at: goal.due_at,
        status: goal.status,
        assigned_to: goal.assignee ? String(goal.assignee.id) : NONE,
        task_ids: goal.tasks.map((task) => task.id),
      });
    } else {
      reset();
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, goal]);

  const toggleTask = (id: number, checked: boolean) => {
    setData(
      "task_ids",
      checked
        ? [...data.task_ids, id]
        : data.task_ids.filter((taskId) => taskId !== id),
    );
  };

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    transform((form) => ({
      ...form,
      platform: form.platform === NONE ? null : form.platform,
      assigned_to: form.assigned_to === NONE ? null : form.assigned_to,
      custom_metric: form.metric === "custom" ? form.custom_metric : null,
    }));

    const options = {
      preserveScroll: true,
      onSuccess: () => onOpenChange(false),
    };
    if (isEdit) {
      put(`/dashboard/projects/${project.uuid}/goals/${goal.uuid}`, options);
    } else {
      post(`/dashboard/projects/${project.uuid}/goals`, options);
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>
            {isEdit ? t("goals:edit") : t("goals:create")}
          </DialogTitle>
          <DialogDescription>{t("goals:form_description")}</DialogDescription>
        </DialogHeader>
        <form onSubmit={submit} className="space-y-5">
          <Field label={t("goals:name")} error={errors.name}>
            <Input
              value={data.name}
              onChange={(event) => setData("name", event.target.value)}
              autoFocus
            />
          </Field>
          <Field label={t("goals:description")} error={errors.description}>
            <Textarea
              value={data.description}
              onChange={(event) => setData("description", event.target.value)}
              rows={3}
            />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label={t("goals:platform")} error={errors.platform}>
              <Select
                value={data.platform}
                onValueChange={(value) => setData("platform", value)}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={NONE}>{t("goals:no_platform")}</SelectItem>
                  {platforms.map((platform) => (
                    <SelectItem key={platform} value={platform}>
                      {t(`goals:platform_${platform}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Field>
            <Field label={t("common:status")} error={errors.status}>
              <Select
                value={data.status}
                onValueChange={(value) => setData("status", value)}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {statuses.map((status) => (
                    <SelectItem key={status} value={status}>
                      {t(`goals:status_${status}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Field>
            <Field label={t("goals:metric")} error={errors.metric}>
              <Select
                value={data.metric}
                onValueChange={(value) => setData("metric", value)}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {metrics.map((metric) => (
                    <SelectItem key={metric} value={metric}>
                      {t(`goals:metric_${metric}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Field>
            <Field label={t("goals:unit")} error={errors.unit}>
              <Select
                value={data.unit}
                onValueChange={(value) => setData("unit", value)}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {units.map((unit) => (
                    <SelectItem key={unit} value={unit}>
                      {t(`goals:unit_${unit}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Field>
          </div>

          {data.metric === "custom" && (
            <Field
              label={t("goals:custom_metric")}
              error={errors.custom_metric}
            >
              <Input
                value={data.custom_metric}
                onChange={(event) =>
                  setData("custom_metric", event.target.value)
                }
              />
            </Field>
          )}

          <div className="grid gap-4 sm:grid-cols-2">
            <Field
              label={t("goals:initial_value")}
              error={errors.initial_value}
            >
              <Input
                type="number"
                step="0.01"
                value={data.initial_value}
                onChange={(event) =>
                  setData("initial_value", event.target.value)
                }
              />
            </Field>
            <Field label={t("goals:target_value")} error={errors.target_value}>
              <Input
                type="number"
                step="0.01"
                value={data.target_value}
                onChange={(event) =>
                  setData("target_value", event.target.value)
                }
              />
            </Field>
            <Field label={t("goals:starts_at")} error={errors.starts_at}>
              <Input
                type="date"
                value={data.starts_at}
                onChange={(event) => setData("starts_at", event.target.value)}
              />
            </Field>
            <Field label={t("goals:due_at")} error={errors.due_at}>
              <Input
                type="date"
                value={data.due_at}
                onChange={(event) => setData("due_at", event.target.value)}
              />
            </Field>
            <Field label={t("goals:assignee")} error={errors.assigned_to}>
              <Select
                value={data.assigned_to}
                onValueChange={(value) => setData("assigned_to", value)}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={NONE}>{t("goals:unassigned")}</SelectItem>
                  {assignableUsers.map((user) => (
                    <SelectItem key={user.id} value={String(user.id)}>
                      {user.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Field>
          </div>

          <Field
            label={t("goals:related_tasks")}
            hint={t("goals:tasks_optional")}
            error={errors.task_ids}
          >
            <ScrollArea className="h-36 rounded-md border p-3">
              {projectTasks.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                  {t("goals:no_tasks_available")}
                </p>
              ) : (
                projectTasks.map((task) => (
                  <label
                    key={task.id}
                    className="flex cursor-pointer items-start gap-3 rounded px-1 py-2 hover:bg-muted"
                  >
                    <Checkbox
                      checked={data.task_ids.includes(task.id)}
                      onCheckedChange={(checked) =>
                        toggleTask(task.id, checked === true)
                      }
                    />
                    <span className="text-sm">
                      <span className="text-muted-foreground">#{task.ref}</span>{" "}
                      {task.title}
                    </span>
                  </label>
                ))
              )}
            </ScrollArea>
          </Field>

          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              onClick={() => onOpenChange(false)}
            >
              {t("common:cancel")}
            </Button>
            <ButtonLoader
              type="submit"
              loading={processing}
              icon={isEdit ? undefined : Plus}
            >
              {isEdit ? t("common:save") : t("goals:create")}
            </ButtonLoader>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function Field({
  label,
  hint,
  error,
  children,
}: {
  label: string;
  hint?: string;
  error?: string;
  children: React.ReactNode;
}) {
  return (
    <div className="space-y-2">
      <Label>{label}</Label>
      {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
      {children}
      {error && <p className="text-sm text-destructive">{error}</p>}
    </div>
  );
}
