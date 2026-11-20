// =============================================================================
// AUTO-GENERATED . DO NOT EDIT
// Generated: 2026-06-04 23:57:28 via `php artisan types:generate`
// 9 model(s) . custom types go in separate *.d.ts files
// =============================================================================
export interface Invoice {
  id: number;
  uuid: string;
  ref: string;
  project_id: number;
  title: string;
  amount: number;
  paid_amount: number;
  status: string;
  issued_at: string;
  description: string | null;
  notes: string | null;
  task_refs: unknown[] | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface InvoicePayment {
  id: number;
  invoice_id: number;
  amount: number;
  paid_at: string;
  note: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface Project {
  id: number;
  uuid: string;
  name: string;
  slug: string;
  description: string | null;
  status: string;
  currency: string;
  logo_path: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface Settings {
  id: number;
  key: string;
  value: string | null;
  type: string;
  created_at: string | null;
  updated_at: string | null;
}

export interface Tag {
  id: number;
  uuid: string;
  name: string;
  color: string;
  created_at: string | null;
  updated_at: string | null;
}

export interface Task {
  id: number;
  uuid: string;
  ref: string;
  project_id: number;
  title: string;
  description: string | null;
  status: string;
  priority: string;
  position: number;
  estimated_hours: number | null;
  assigned_to: number | null;
  created_by: number | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface TimeEntry {
  id: number;
  uuid: string;
  task_id: number;
  user_id: number;
  minutes: number;
  spent_on: string;
  note: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface TimesheetSnapshot {
  id: number;
  uuid: string;
  user_id: number | null;
  user_name: string;
  user_avatar: string | null;
  period: string;
  estimated_hours: number;
  actual_minutes: number;
  price_per_hour: number | null;
  currency: string | null;
  total_cost: number | null;
  details: unknown[] | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface User {
  id: number;
  uuid: string;
  name: string;
  email: string;
  email_verified_at: string | null;
  avatar: string | null;
  price_per_hour: number | null;
  currency: string | null;
  created_at: string | null;
  updated_at: string | null;
}
