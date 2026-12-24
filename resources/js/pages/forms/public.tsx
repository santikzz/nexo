import { Head } from '@inertiajs/react';
import axios from 'axios';
import { ArrowLeft, ArrowRight, CircleCheck, Loader2, Lock } from 'lucide-react';
import { useState } from 'react';

import AppLogoIcon from '@/components/app-logo-icon';
import { QuestionField } from '@/components/forms/question-field';
import { type Answers, type FormSection, isAnswered } from '@/components/forms/types';
import { type SaveState, useFormAnswers } from '@/components/forms/use-form-answers';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';

interface PublicForm {
    token: string;
    title: string;
    description: string | null;
    success_message: string | null;
    is_open: boolean;
    submitted: boolean;
    sections: FormSection[];
    answers: Answers;
}

// the step where the client left off, on this device
const stepKey = (token: string) => `form-step:${token}`;

const readStep = (form: PublicForm) => {
    const step = Number(localStorage.getItem(stepKey(form.token)));
    return Number.isInteger(step) && step >= 0 && step < form.sections.length ? step : 0;
};

export default function PublicFormPage({ form }: { form: PublicForm }) {
    const [done, setDone] = useState(form.submitted);
    // lives here and not in the steps: editing after sending must start from what was just sent
    const draft = useFormAnswers(form.token, form.answers);

    return (
        <div className="min-h-svh bg-muted/40">
            <Head title={form.title} />
            {!form.is_open ? (
                <Message icon={<Lock className="size-8 text-muted-foreground" />} title={form.title} text={t('forms:closed')} />
            ) : done ? (
                <Message
                    icon={<CircleCheck className="size-8 text-primary" />}
                    title={t('forms:thanks')}
                    text={form.success_message ?? t('forms:thanks_text')}
                >
                    <Button variant="outline" onClick={() => setDone(false)}>
                        {t('forms:edit_answers')}
                    </Button>
                </Message>
            ) : (
                <FormSteps form={form} draft={draft} onDone={() => setDone(true)} />
            )}
        </div>
    );
}

// one section per step, so a long form never looks endless
function FormSteps({ form, draft, onDone }: { form: PublicForm; draft: ReturnType<typeof useFormAnswers>; onDone: () => void }) {
    const { answers, saveState, change, changeFiles, flush } = draft;
    const [step, setStep] = useState(() => readStep(form));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sending, setSending] = useState(false);

    const section = form.sections[step];
    const isLast = step === form.sections.length - 1;

    const goTo = (next: number) => {
        setStep(next);
        localStorage.setItem(stepKey(form.token), String(next));
        window.scrollTo({ top: 0 });
    };

    const showErrors = (next: Record<string, string>, target: number) => {
        setErrors(next);
        if (target !== step) goTo(target);
        // wait for the step to render before moving to its first question with a problem
        window.setTimeout(() => {
            const first = form.sections[target].questions.find((question) => next[question.id]);
            if (first) document.getElementById(first.id)?.scrollIntoView({ behavior: 'smooth' });
        }, 50);
    };

    const stepIsComplete = () => {
        const missing = section.questions.filter((question) => question.required && !isAnswered(question, answers[question.id]));
        if (missing.length === 0) return true;

        showErrors(Object.fromEntries(missing.map((question) => [question.id, t('forms:question_required')])), step);
        return false;
    };

    const submit = async () => {
        setSending(true);
        setErrors({});
        try {
            await flush();
            await axios.post(`/f/${form.token}/submit`, { answers });
            localStorage.removeItem(stepKey(form.token));
            window.scrollTo({ top: 0 });
            onDone();
        } catch (error) {
            const data = axios.isAxiosError(error) ? error.response?.data : null;
            const problems: Record<string, string> = {
                ...Object.fromEntries((data?.missing ?? []).map((id: string) => [id, t('forms:question_required')])),
                ...Object.fromEntries((data?.invalid ?? []).map((id: string) => [id, t('forms:email_invalid')])),
            };
            const target = form.sections.findIndex((item) => item.questions.some((question) => problems[question.id]));
            if (target >= 0) showErrors(problems, target);
            else setErrors({ submit: t('forms:submit_failed') });
        } finally {
            setSending(false);
        }
    };

    const next = () => {
        if (!stepIsComplete()) return;
        if (isLast) {
            void submit();
            return;
        }
        void flush();
        setErrors({});
        goTo(step + 1);
    };

    return (
        <>
            <header className="sticky top-0 z-10 border-b bg-background">
                <div className="mx-auto max-w-2xl space-y-2 px-4 py-3">
                    <div className="flex items-center justify-between gap-4 text-sm">
                        <span className="flex items-center gap-2.5 font-medium">
                            <AppLogoIcon className="size-6" />
                            {t('forms:step', { step: step + 1, total: form.sections.length })}
                        </span>
                        <SaveIndicator state={saveState} />
                    </div>
                    <Progress className="h-1.5" value={((step + 1) / form.sections.length) * 100} />
                </div>
            </header>

            <main className="mx-auto max-w-2xl px-4 py-8">
                {step === 0 && (
                    <div className="mb-8 space-y-3">
                        <h1 className="text-2xl font-semibold tracking-tight text-balance">{form.title}</h1>
                        {form.description && <p className="whitespace-pre-line text-muted-foreground">{form.description}</p>}
                        <p className="text-sm text-muted-foreground">{t('forms:autosave_hint')}</p>
                    </div>
                )}

                <div className="space-y-8 rounded-xl border bg-background p-5 sm:p-8">
                    {(section.title || section.description) && (
                        <div className="space-y-1">
                            {section.title && <h2 className="text-lg font-semibold">{section.title}</h2>}
                            {section.description && <p className="text-sm whitespace-pre-line text-muted-foreground">{section.description}</p>}
                        </div>
                    )}
                    {section.questions.map((question) => (
                        <QuestionField
                            key={question.id}
                            token={form.token}
                            question={question}
                            value={answers[question.id]}
                            error={errors[question.id]}
                            onChange={(value) => {
                                change(question.id, value);
                                if (errors[question.id]) setErrors((current) => ({ ...current, [question.id]: '' }));
                            }}
                            onFilesChange={(update) => changeFiles(question.id, update)}
                        />
                    ))}
                </div>

                {errors.submit && (
                    <p role="alert" className="mt-4 text-sm text-destructive">
                        {errors.submit}
                    </p>
                )}

                <div className="mt-6 flex justify-between gap-3">
                    {step > 0 ? (
                        <Button variant="outline" size="lg" onClick={() => goTo(step - 1)} disabled={sending}>
                            <ArrowLeft className="size-4" />
                            {t('common:back')}
                        </Button>
                    ) : (
                        <span />
                    )}
                    <Button size="lg" onClick={next} disabled={sending}>
                        {sending && <Loader2 className="size-4 animate-spin" />}
                        {isLast ? t('forms:submit') : t('common:next')}
                        {!isLast && <ArrowRight className="size-4" />}
                    </Button>
                </div>
            </main>
        </>
    );
}

function SaveIndicator({ state }: { state: SaveState }) {
    if (state === 'idle') return null;

    return (
        <span role="status" className={state === 'error' ? 'text-xs text-destructive' : 'text-xs text-muted-foreground'}>
            {t(`forms:save_${state}`)}
        </span>
    );
}

function Message({ icon, title, text, children }: { icon: React.ReactNode; title: string; text: string; children?: React.ReactNode }) {
    return (
        <main className="mx-auto flex min-h-svh max-w-lg flex-col items-center justify-center gap-4 px-4 py-12 text-center">
            {icon}
            <h1 className="text-2xl font-semibold tracking-tight text-balance">{title}</h1>
            <p className="whitespace-pre-line text-muted-foreground">{text}</p>
            {children}
        </main>
    );
}
