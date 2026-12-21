import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { cn } from '@/lib/utils';

import type { ChoiceAnswer, FormQuestion } from './types';

interface Props {
    question: FormQuestion;
    value: ChoiceAnswer | undefined;
    onChange: (value: ChoiceAnswer | undefined) => void;
}

const OTHER = '__other__';
const EMPTY: ChoiceAnswer = { choices: [], other: null };

const optionClass = (picked: boolean, disabled = false) =>
    cn(
        'flex min-h-11 cursor-pointer items-center gap-3 rounded-md border px-3 py-2 text-sm transition-colors',
        picked ? 'border-primary bg-primary/5' : 'hover:bg-muted',
        disabled && 'cursor-not-allowed opacity-50',
    );

export function SingleChoiceInput({ question, value = EMPTY, onChange }: Props) {
    const picked = value.other !== null ? OTHER : (value.choices[0] ?? '');
    const pick = (option: string) => onChange(option === OTHER ? { choices: [], other: '' } : { choices: [option], other: null });

    return (
        <div className="space-y-2">
            <RadioGroup value={picked} onValueChange={pick} className="gap-2" aria-labelledby={`${question.id}-label`}>
                {question.options?.map((option) => (
                    <label key={option} className={optionClass(picked === option)}>
                        <RadioGroupItem value={option} />
                        <span>{option}</span>
                    </label>
                ))}
                {question.allow_other && (
                    <label className={optionClass(picked === OTHER)}>
                        <RadioGroupItem value={OTHER} />
                        <span>{t('forms:other')}</span>
                    </label>
                )}
            </RadioGroup>
            {value.other !== null && <OtherInput value={value.other} onChange={(other) => onChange({ choices: [], other })} />}
            {picked !== '' && !question.required && (
                <button
                    type="button"
                    className="text-xs text-muted-foreground underline-offset-4 hover:underline"
                    onClick={() => onChange(undefined)}
                >
                    {t('forms:clear_choice')}
                </button>
            )}
        </div>
    );
}

export function MultipleChoiceInput({ question, value = EMPTY, onChange }: Props) {
    const count = value.choices.length + (value.other !== null ? 1 : 0);
    const full = !!question.max && count >= question.max;

    const update = (next: ChoiceAnswer) => onChange(next.choices.length === 0 && next.other === null ? undefined : next);
    const toggle = (option: string, on: boolean) =>
        update({ ...value, choices: on ? [...value.choices, option] : value.choices.filter((item) => item !== option) });

    return (
        <div className="space-y-2">
            <p className="text-xs text-muted-foreground">
                {question.max ? t('forms:pick_up_to', { max: question.max, count }) : t('forms:pick_many')}
            </p>
            <div className="grid gap-2 sm:grid-cols-2" role="group" aria-labelledby={`${question.id}-label`}>
                {question.options?.map((option) => {
                    const picked = value.choices.includes(option);
                    return (
                        <label key={option} className={optionClass(picked, full && !picked)}>
                            <Checkbox checked={picked} disabled={full && !picked} onCheckedChange={(on) => toggle(option, on === true)} />
                            <span>{option}</span>
                        </label>
                    );
                })}
                {question.allow_other && (
                    <label className={optionClass(value.other !== null, full && value.other === null)}>
                        <Checkbox
                            checked={value.other !== null}
                            disabled={full && value.other === null}
                            onCheckedChange={(on) => update({ ...value, other: on === true ? '' : null })}
                        />
                        <span>{t('forms:other')}</span>
                    </label>
                )}
            </div>
            {value.other !== null && <OtherInput value={value.other} onChange={(other) => onChange({ ...value, other })} />}
        </div>
    );
}

function OtherInput({ value, onChange }: { value: string; onChange: (value: string) => void }) {
    return (
        <Input
            autoFocus={value === ''}
            value={value}
            maxLength={500}
            className="h-11 text-base md:text-sm"
            aria-label={t('forms:other')}
            placeholder={t('forms:other_placeholder')}
            onChange={(event) => onChange(event.target.value)}
        />
    );
}
