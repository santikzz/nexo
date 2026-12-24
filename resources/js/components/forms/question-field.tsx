import type { ComponentProps } from 'react';

import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';

import { MultipleChoiceInput, SingleChoiceInput } from './choice-input';
import { FilesInput } from './files-input';
import { type Answer, type ChoiceAnswer, type FileAnswer, type FormQuestion, type GridAnswer, SCALE } from './types';

interface Props {
    token: string;
    question: FormQuestion;
    value: Answer | undefined;
    error?: string;
    onChange: (value: Answer | undefined) => void;
    onFilesChange: (update: (files: FileAnswer[]) => FileAnswer[]) => void;
}

const TEXT_INPUTS = {
    short: { type: 'text', maxLength: 500 },
    email: { type: 'email', maxLength: 255, autoComplete: 'email' },
    // not type="url": it would refuse "www.example.com"
    link: { type: 'text', inputMode: 'url', maxLength: 2000 },
    date: { type: 'date', className: 'w-auto min-w-44' },
} as const;

// tall enough for a finger; 16px keeps iphones from zooming in
const INPUT_CLASS = 'h-11 text-base md:text-sm';

// one question as the client sees it
export function QuestionField({ token, question, value, error, onChange, onFilesChange }: Props) {
    return (
        <div id={question.id} className="scroll-mt-24 space-y-3">
            <div className="space-y-1">
                <label id={`${question.id}-label`} htmlFor={`${question.id}-input`} className="block leading-snug font-medium">
                    {question.label}
                    {question.required && (
                        <span className="text-destructive" title={t('common:required')}>
                            {' '}
                            *
                        </span>
                    )}
                </label>
                {question.help && <p className="text-sm whitespace-pre-line text-muted-foreground">{question.help}</p>}
            </div>

            <QuestionInput {...{ token, question, value, onChange, onFilesChange }} />

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

function QuestionInput({ token, question, value, onChange, onFilesChange }: Omit<Props, 'error'>) {
    const id = `${question.id}-input`;

    switch (question.type) {
        case 'long':
            return (
                <Textarea
                    id={id}
                    rows={4}
                    maxLength={10000}
                    className="field-sizing-content min-h-24 text-base md:text-sm"
                    value={(value as string) ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                />
            );
        case 'single':
            return <SingleChoiceInput question={question} value={value as ChoiceAnswer | undefined} onChange={onChange} />;
        case 'multiple':
            return <MultipleChoiceInput question={question} value={value as ChoiceAnswer | undefined} onChange={onChange} />;
        case 'scale':
            return (
                <div className="space-y-1.5">
                    <ScalePicker label={question.label} value={value as number | undefined} onChange={onChange} />
                    <div className="flex justify-between gap-6 text-xs text-muted-foreground">
                        <span>{question.min_label}</span>
                        <span className="text-right">{question.max_label}</span>
                    </div>
                </div>
            );
        case 'grid':
            return <GridInput question={question} value={value as GridAnswer | undefined} onChange={onChange} />;
        case 'files':
            return <FilesInput token={token} questionId={question.id} value={value as FileAnswer[] | undefined} onChange={onFilesChange} />;
        default:
            return <TextInput id={id} type={question.type} value={(value as string) ?? ''} onChange={onChange} />;
    }
}

function TextInput({ id, type, value, onChange }: { id: string; type: keyof typeof TEXT_INPUTS; value: string; onChange: Props['onChange'] }) {
    const { className, ...props }: ComponentProps<'input'> = TEXT_INPUTS[type];
    return <Input id={id} {...props} className={cn(INPUT_CLASS, className)} value={value} onChange={(event) => onChange(event.target.value)} />;
}

function GridInput({ question, value = {}, onChange }: { question: FormQuestion; value?: GridAnswer; onChange: Props['onChange'] }) {
    const mark = (row: number, picked: number | undefined) => {
        const next = { ...value };
        if (picked === undefined) delete next[row];
        else next[row] = picked;
        onChange(Object.keys(next).length > 0 ? next : undefined);
    };

    return (
        <div className="space-y-4">
            {question.rows?.map((row, index) => (
                <div key={index} className="space-y-1.5">
                    <div className="flex justify-between gap-4 text-sm">
                        <span>{row.left}</span>
                        <span className="text-right">{row.right}</span>
                    </div>
                    <ScalePicker label={`${row.left} / ${row.right}`} value={value[index]} onChange={(picked) => mark(index, picked)} />
                </div>
            ))}
        </div>
    );
}

// tapping the picked number again clears it
function ScalePicker({ label, value, onChange }: { label: string; value: number | undefined; onChange: (value: number | undefined) => void }) {
    return (
        <ToggleGroup
            type="single"
            variant="outline"
            className="w-full"
            aria-label={label}
            value={value ? String(value) : ''}
            onValueChange={(picked) => onChange(picked ? Number(picked) : undefined)}
        >
            {SCALE.map((mark) => (
                <ToggleGroupItem
                    key={mark}
                    value={String(mark)}
                    className="h-11 flex-1 tabular-nums data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                >
                    {mark}
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}
