import type { FormQuestion, FormSection, GridRow, QuestionType } from './types';

// a question while it is edited: options and rows are plain text, one per line, so
// a list can be pasted from anywhere
export interface QuestionDraft {
    id: string;
    type: QuestionType;
    label: string;
    help: string;
    required: boolean;
    options: string;
    allow_other: boolean;
    max: string;
    rows: string;
    min_label: string;
    max_label: string;
}

export interface SectionDraft {
    key: string;
    title: string;
    description: string;
    questions: QuestionDraft[];
}

const newId = () => crypto.randomUUID().replaceAll('-', '').slice(0, 12);

export const newQuestion = (): QuestionDraft => ({
    id: newId(),
    type: 'short',
    label: '',
    help: '',
    required: false,
    options: '',
    allow_other: false,
    max: '',
    rows: '',
    min_label: '',
    max_label: '',
});

export const newSection = (): SectionDraft => ({ key: newId(), title: '', description: '', questions: [newQuestion()] });

export const copyQuestion = (question: QuestionDraft): QuestionDraft => ({ ...question, id: newId() });

export const toDraft = (sections: FormSection[]): SectionDraft[] =>
    sections.map((section) => ({
        key: newId(),
        title: section.title ?? '',
        description: section.description ?? '',
        questions: section.questions.map((question) => ({
            id: question.id,
            type: question.type,
            label: question.label,
            help: question.help ?? '',
            required: question.required,
            options: question.options?.join('\n') ?? '',
            allow_other: question.allow_other ?? false,
            max: question.max ? String(question.max) : '',
            rows: question.rows?.map((row) => `${row.left} — ${row.right}`).join('\n') ?? '',
            min_label: question.min_label ?? '',
            max_label: question.max_label ?? '',
        })),
    }));

// drops empty lines and the bullets of a pasted list
const lines = (text: string) => [
    ...new Set(
        text
            .split('\n')
            .map((line) => line.replace(/^\s*[-*•]\s+/, '').trim())
            .filter(Boolean),
    ),
];

// "Seria — Divertida", with any dash or a bar between the two extremes
const parseRow = (line: string): GridRow | null => {
    const [left, right, ...rest] = line.split(/\s+[—–-]\s+|\s*\|\s*/).map((part) => part.trim());
    return left && right && rest.length === 0 ? { left, right } : null;
};

// the reason a question cannot be saved, as a translation key
export function questionProblem(question: QuestionDraft): string | null {
    if (!question.label.trim()) return 'forms:problem_label';
    if ((question.type === 'single' || question.type === 'multiple') && lines(question.options).length === 0) return 'forms:problem_options';
    if (question.type === 'grid') {
        const rows = lines(question.rows).map(parseRow);
        if (rows.length === 0 || rows.includes(null)) return 'forms:problem_rows';
    }
    return null;
}

const fromDraft = (question: QuestionDraft): FormQuestion => ({
    id: question.id,
    type: question.type,
    label: question.label.trim(),
    help: question.help.trim() || null,
    required: question.required,
    ...((question.type === 'single' || question.type === 'multiple') && {
        options: lines(question.options),
        allow_other: question.allow_other,
    }),
    ...(question.type === 'multiple' && { max: Number(question.max) || null }),
    ...(question.type === 'grid' && {
        rows: lines(question.rows)
            .map(parseRow)
            .filter((row) => row !== null),
    }),
    ...(question.type === 'scale' && { min_label: question.min_label.trim() || null, max_label: question.max_label.trim() || null }),
});

export const fromDrafts = (sections: SectionDraft[]): FormSection[] =>
    sections.map((section) => ({
        title: section.title.trim() || null,
        description: section.description.trim() || null,
        questions: section.questions.map(fromDraft),
    }));
