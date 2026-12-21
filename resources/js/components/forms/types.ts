// mirrors App\Support\FormSchema
export const QUESTION_TYPES = ['short', 'long', 'email', 'link', 'date', 'single', 'multiple', 'scale', 'grid', 'files'] as const;

export type QuestionType = (typeof QUESTION_TYPES)[number];

export const SCALE = [1, 2, 3, 4, 5];

export interface GridRow {
    left: string;
    right: string;
}

export interface FormQuestion {
    id: string;
    type: QuestionType;
    label: string;
    help: string | null;
    required: boolean;
    options?: string[];
    allow_other?: boolean;
    max?: number | null;
    rows?: GridRow[];
    min_label?: string | null;
    max_label?: string | null;
}

export interface FormSection {
    title: string | null;
    description: string | null;
    questions: FormQuestion[];
}

export interface ChoiceAnswer {
    choices: string[];
    // null: "other" is not picked; an empty string: picked, nothing written yet
    other: string | null;
}

export interface FileAnswer {
    id: string;
    name: string;
    size: number;
}

export type GridAnswer = Record<string, number>;

export type Answer = string | number | ChoiceAnswer | GridAnswer | FileAnswer[];

export type Answers = Record<string, Answer | undefined>;

export type FormStatus = 'sent' | 'started' | 'submitted';

export interface ProjectOption {
    uuid: string;
    name: string;
}

export interface ClientFormSummary {
    uuid: string;
    name: string;
    client_name: string;
    title: string;
    status: FormStatus;
    is_open: boolean;
    url: string;
    answered: number;
    questions_count: number;
    project: ProjectOption | null;
    submitted_at: string | null;
    created_at: string;
}

export interface FormTemplateSummary {
    uuid: string;
    name: string;
    title: string;
    sections_count: number;
    questions_count: number;
}

export function isAnswered(question: FormQuestion, answer: Answer | undefined): boolean {
    if (answer === undefined) return false;

    switch (question.type) {
        case 'single':
        case 'multiple': {
            const { choices, other } = answer as ChoiceAnswer;
            return choices.length > 0 || !!other?.trim();
        }
        case 'grid':
            return Object.keys(answer).length === (question.rows?.length ?? 0);
        case 'files':
            return (answer as FileAnswer[]).length > 0;
        case 'scale':
            return true;
        default:
            return (answer as string).trim() !== '';
    }
}

export const formatSize = (bytes: number) =>
    bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
