export interface GoalUser {
  id: number;
  name: string;
  avatar?: string | null;
}

export interface GoalTask {
  id: number;
  uuid: string;
  ref: string;
  title: string;
  status: string;
}

export interface GoalMeasurement {
  id: number;
  value: number;
  note?: string | null;
  recorded_at: string;
  recorder?: GoalUser | null;
}

export interface Goal {
  uuid: string;
  name: string;
  description?: string | null;
  platform?: string | null;
  metric: string;
  custom_metric?: string | null;
  unit: string;
  initial_value: number;
  target_value: number;
  current_value: number;
  starts_at: string;
  due_at: string;
  status: string;
  result_progress: number;
  execution_progress: number | null;
  is_overdue: boolean;
  is_at_risk: boolean;
  assignee?: GoalUser | null;
  tasks: GoalTask[];
  measurements: GoalMeasurement[];
}

export interface GoalProject {
  uuid: string;
  name: string;
  currency: string;
}
