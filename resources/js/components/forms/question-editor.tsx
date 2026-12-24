import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { ChevronDown, Copy, GripVertical, Trash2 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

import type { QuestionDraft } from './template-draft';
import { QUESTION_TYPES, type QuestionType } from './types';

interface Props {
    question: QuestionDraft;
    number: number;
    open: boolean;
    problem?: string | null;
    onToggle: () => void;
    onChange: (question: QuestionDraft) => void;
    onDuplicate: () => void;
    onRemove: () => void;
}

// one question of a template: a compact row that opens to edit it
export function QuestionEditor({ question, number, open, problem, onToggle, onChange, onDuplicate, onRemove }: Props) {
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({ id: question.id });
    const set = (changes: Partial<QuestionDraft>) => onChange({ ...question, ...changes });
    const field = (name: string) => `${question.id}-${name}`;
    const isChoice = question.type === 'single' || question.type === 'multiple';

    return (
        <li
            ref={setNodeRef}
            style={{ transform: CSS.Translate.toString(transform), transition }}
            className={cn('rounded-md border bg-background', problem && 'border-destructive', isDragging && 'relative z-10 opacity-80')}
        >
            <div className="flex items-center gap-1 p-1.5">
                <button
                    ref={setActivatorNodeRef}
                    type="button"
                    aria-label={t('forms:drag_question')}
                    className="cursor-grab touch-none rounded p-1.5 text-muted-foreground hover:bg-muted"
                    {...attributes}
                    {...listeners}
                >
                    <GripVertical className="size-4" />
                </button>
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={onToggle}
                    className="flex min-w-0 flex-1 items-center gap-2 py-1 text-left text-sm"
                >
                    <span className="w-6 shrink-0 text-right text-muted-foreground tabular-nums">{number}</span>
                    <span className={cn('min-w-0 flex-1 truncate', !question.label && 'text-muted-foreground')}>
                        {question.label || t('forms:question_untitled')}
                        {question.required && <span className="text-destructive"> *</span>}
                    </span>
                    <span className="hidden shrink-0 text-xs text-muted-foreground sm:inline">{t(`forms:type_${question.type}`)}</span>
                    <ChevronDown className={cn('size-4 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')} />
                </button>
            </div>

            {open && (
                <div className="space-y-4 border-t p-4">
                    {problem && (
                        <p role="alert" className="text-sm text-destructive">
                            {t(problem)}
                        </p>
                    )}

                    <div className="grid gap-4 sm:grid-cols-[1fr_12rem]">
                        <div className="space-y-2">
                            <Label htmlFor={field('label')}>{t('forms:question')}</Label>
                            <Input
                                id={field('label')}
                                autoFocus={!question.label}
                                maxLength={500}
                                value={question.label}
                                onChange={(event) => set({ label: event.target.value })}
                            />
                        </div>
                        <div className="space-y-2">
                            <Label>{t('forms:question_type')}</Label>
                            <Select value={question.type} onValueChange={(type) => set({ type: type as QuestionType })}>
                                <SelectTrigger className="w-full" aria-label={t('forms:question_type')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {QUESTION_TYPES.map((type) => (
                                        <SelectItem key={type} value={type}>
                                            {t(`forms:type_${type}`)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor={field('help')}>{t('forms:question_help')}</Label>
                        <Textarea
                            id={field('help')}
                            rows={2}
                            maxLength={1000}
                            value={question.help}
                            onChange={(event) => set({ help: event.target.value })}
                        />
                    </div>

                    {isChoice && (
                        <div className="space-y-2">
                            <Label htmlFor={field('options')}>{t('forms:options')}</Label>
                            <Textarea
                                id={field('options')}
                                rows={6}
                                placeholder={t('forms:options_placeholder')}
                                value={question.options}
                                onChange={(event) => set({ options: event.target.value })}
                            />
                            <p className="text-xs text-muted-foreground">{t('forms:options_hint')}</p>
                            <div className="flex flex-wrap items-center gap-x-6 gap-y-3 pt-1">
                                <Label className="flex items-center gap-2 font-normal">
                                    <Switch checked={question.allow_other} onCheckedChange={(allow_other) => set({ allow_other })} />
                                    {t('forms:allow_other')}
                                </Label>
                                {question.type === 'multiple' && (
                                    <Label className="flex items-center gap-2 font-normal">
                                        {t('forms:max_options')}
                                        <Input
                                            type="number"
                                            min={1}
                                            max={60}
                                            className="w-20"
                                            value={question.max}
                                            onChange={(event) => set({ max: event.target.value })}
                                        />
                                    </Label>
                                )}
                            </div>
                        </div>
                    )}

                    {question.type === 'grid' && (
                        <div className="space-y-2">
                            <Label htmlFor={field('rows')}>{t('forms:rows')}</Label>
                            <Textarea
                                id={field('rows')}
                                rows={6}
                                placeholder={t('forms:rows_placeholder')}
                                value={question.rows}
                                onChange={(event) => set({ rows: event.target.value })}
                            />
                            <p className="text-xs text-muted-foreground">{t('forms:rows_hint')}</p>
                        </div>
                    )}

                    {question.type === 'scale' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor={field('min')}>{t('forms:min_label')}</Label>
                                <Input
                                    id={field('min')}
                                    maxLength={200}
                                    value={question.min_label}
                                    onChange={(event) => set({ min_label: event.target.value })}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor={field('max')}>{t('forms:max_label')}</Label>
                                <Input
                                    id={field('max')}
                                    maxLength={200}
                                    value={question.max_label}
                                    onChange={(event) => set({ max_label: event.target.value })}
                                />
                            </div>
                        </div>
                    )}

                    <div className="flex items-center justify-between gap-2 border-t pt-3">
                        <Label className="flex items-center gap-2 font-normal">
                            <Switch checked={question.required} onCheckedChange={(required) => set({ required })} />
                            {t('common:required')}
                        </Label>
                        <div className="flex gap-1">
                            <Button type="button" variant="ghost" size="sm" onClick={onDuplicate}>
                                <Copy className="size-4" />
                                {t('forms:duplicate')}
                            </Button>
                            <Button type="button" variant="ghost" size="sm" className="text-destructive" onClick={onRemove}>
                                <Trash2 className="size-4" />
                                {t('common:delete')}
                            </Button>
                        </div>
                    </div>
                </div>
            )}
        </li>
    );
}
