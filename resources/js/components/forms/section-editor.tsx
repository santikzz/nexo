import { closestCenter, DndContext, type DragEndEvent, KeyboardSensor, PointerSensor, useSensor, useSensors } from '@dnd-kit/core';
import { arrayMove, SortableContext, sortableKeyboardCoordinates, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

import { QuestionEditor } from './question-editor';
import { copyQuestion, newQuestion, type QuestionDraft, type SectionDraft } from './template-draft';

interface Props {
    section: SectionDraft;
    index: number;
    total: number;
    firstNumber: number; // questions count across the whole form
    openId: string | null;
    problems: Record<string, string>;
    onOpen: (id: string | null) => void;
    onChange: (section: SectionDraft) => void;
    onMove: (step: -1 | 1) => void;
    onRemove: () => void;
}

export function SectionEditor({ section, index, total, firstNumber, openId, problems, onOpen, onChange, onMove, onRemove }: Props) {
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );
    const setQuestions = (questions: QuestionDraft[]) => onChange({ ...section, questions });

    const insert = (question: QuestionDraft, at: number) => {
        setQuestions([...section.questions.slice(0, at), question, ...section.questions.slice(at)]);
        onOpen(question.id);
    };

    const onDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) return;
        const position = (id: string | number) => section.questions.findIndex((question) => question.id === id);
        setQuestions(arrayMove(section.questions, position(active.id), position(over.id)));
    };

    return (
        <section className="space-y-3 rounded-lg border p-4">
            <div className="flex items-center gap-1">
                <Input
                    className="font-medium"
                    maxLength={150}
                    value={section.title}
                    aria-label={t('forms:section_title')}
                    placeholder={t('forms:section_placeholder', { number: index + 1 })}
                    onChange={(event) => onChange({ ...section, title: event.target.value })}
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    disabled={index === 0}
                    aria-label={t('forms:section_up')}
                    onClick={() => onMove(-1)}
                >
                    <ArrowUp className="size-4" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    disabled={index === total - 1}
                    aria-label={t('forms:section_down')}
                    onClick={() => onMove(1)}
                >
                    <ArrowDown className="size-4" />
                </Button>
                <ConfirmDeleteSimpleDialog
                    onConfirm={onRemove}
                    title={t('forms:section_delete_title')}
                    description={t('forms:section_delete_description', { count: section.questions.length })}
                >
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="text-destructive"
                        disabled={total === 1}
                        aria-label={t('forms:section_delete_title')}
                    >
                        <Trash2 className="size-4" />
                    </Button>
                </ConfirmDeleteSimpleDialog>
            </div>

            <Input
                maxLength={1000}
                value={section.description}
                aria-label={t('forms:section_description')}
                placeholder={t('forms:section_description')}
                onChange={(event) => onChange({ ...section, description: event.target.value })}
            />

            <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
                <SortableContext items={section.questions.map((question) => question.id)} strategy={verticalListSortingStrategy}>
                    <ul className="space-y-2">
                        {section.questions.map((question, position) => (
                            <QuestionEditor
                                key={question.id}
                                question={question}
                                number={firstNumber + position}
                                open={openId === question.id}
                                problem={problems[question.id]}
                                onToggle={() => onOpen(openId === question.id ? null : question.id)}
                                onChange={(next) => setQuestions(section.questions.map((item) => (item.id === next.id ? next : item)))}
                                onDuplicate={() => insert(copyQuestion(question), position + 1)}
                                onRemove={() => setQuestions(section.questions.filter((item) => item.id !== question.id))}
                            />
                        ))}
                    </ul>
                </SortableContext>
            </DndContext>

            <Button type="button" variant="ghost" size="sm" onClick={() => insert(newQuestion(), section.questions.length)}>
                <Plus className="size-4" />
                {t('forms:add_question')}
            </Button>
        </section>
    );
}
