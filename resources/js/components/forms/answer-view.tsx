import { format, parseISO } from 'date-fns';
import { Download } from 'lucide-react';

import { cn } from '@/lib/utils';

import {
    type Answer,
    type ChoiceAnswer,
    type FileAnswer,
    formatSize,
    type FormQuestion,
    type FormSection,
    type GridAnswer,
    isAnswered,
    SCALE,
} from './types';

const choiceList = ({ choices, other }: ChoiceAnswer) => [...choices, ...(other?.trim() ? [t('forms:other_answer', { text: other.trim() })] : [])];

const URL_PATTERN = /(https?:\/\/[^\s<>"]+)/g;

// text with its links made clickable
function LinkedText({ text }: { text: string }) {
    return (
        <p className="break-words whitespace-pre-line">
            {text.split(URL_PATTERN).map((part, index) =>
                index % 2 === 1 ? (
                    <a key={index} href={part} target="_blank" rel="noopener noreferrer" className="text-primary underline underline-offset-4">
                        {part}
                    </a>
                ) : (
                    part
                ),
            )}
        </p>
    );
}

// one answer as the team reads it
export function AnswerView({ question, answer, formUuid }: { question: FormQuestion; answer: Answer | undefined; formUuid: string }) {
    if (answer === undefined) return <p className="text-muted-foreground">{t('forms:no_answer')}</p>;

    switch (question.type) {
        case 'single':
        case 'multiple':
            return (
                <ul className="flex flex-wrap gap-1.5">
                    {choiceList(answer as ChoiceAnswer).map((choice) => (
                        <li key={choice} className="rounded-md border bg-muted/50 px-2 py-0.5">
                            {choice}
                        </li>
                    ))}
                </ul>
            );
        case 'scale':
            return (
                <div className="space-y-1">
                    <Marks picked={answer as number} />
                    <p className="text-xs text-muted-foreground">
                        {[question.min_label && `1: ${question.min_label}`, question.max_label && `5: ${question.max_label}`]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>
            );
        case 'grid':
            return (
                <ul className="space-y-1.5">
                    {question.rows?.map((row, index) => (
                        <li key={index} className="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                            <span className="text-right">{row.left}</span>
                            <Marks picked={(answer as GridAnswer)[index]} />
                            <span>{row.right}</span>
                        </li>
                    ))}
                </ul>
            );
        case 'files':
            return (
                <ul className="space-y-1">
                    {(answer as FileAnswer[]).map((file) => (
                        <li key={file.id}>
                            <a
                                href={`/dashboard/forms/${formUuid}/files/${file.id}`}
                                className="inline-flex items-center gap-2 underline-offset-4 hover:underline"
                            >
                                <Download className="size-4 text-muted-foreground" />
                                {file.name}
                                <span className="text-xs text-muted-foreground">{formatSize(file.size)}</span>
                            </a>
                        </li>
                    ))}
                </ul>
            );
        case 'date':
            return <p>{format(parseISO(answer as string), 'PPP')}</p>;
        default:
            return <LinkedText text={answer as string} />;
    }
}

function Marks({ picked }: { picked: number | undefined }) {
    return (
        <span className="inline-flex gap-1" role="img" aria-label={picked ? t('forms:mark', { mark: picked }) : t('forms:no_answer')}>
            {SCALE.map((mark) => (
                <span
                    key={mark}
                    className={cn(
                        'flex size-6 items-center justify-center rounded text-xs tabular-nums',
                        mark === picked ? 'bg-primary font-medium text-primary-foreground' : 'bg-muted text-muted-foreground',
                    )}
                >
                    {mark}
                </span>
            ))}
        </span>
    );
}

function answerText(question: FormQuestion, answer: Answer): string {
    switch (question.type) {
        case 'single':
        case 'multiple':
            return choiceList(answer as ChoiceAnswer).join(', ');
        case 'scale':
            return `${answer}/5`;
        case 'grid':
            return (question.rows ?? [])
                .flatMap((row, index) => {
                    const mark = (answer as GridAnswer)[index];
                    return mark ? [`- ${row.left} (1) / ${row.right} (5): ${mark}`] : [];
                })
                .join('\n');
        case 'files':
            return (answer as FileAnswer[]).map((file) => file.name).join(', ');
        default:
            return String(answer);
    }
}

// every answered question as markdown, to paste in a brief
export const answersAsText = (sections: FormSection[], answers: Record<string, Answer | undefined>) =>
    sections
        .flatMap((section) => {
            const answered = section.questions.filter(
                (question) => isAnswered(question, answers[question.id]) || (question.type === 'grid' && answers[question.id]),
            );
            if (answered.length === 0) return [];

            return [
                [
                    ...(section.title ? [`## ${section.title}`] : []),
                    ...answered.map((question) => `**${question.label}**\n${answerText(question, answers[question.id]!)}`),
                ].join('\n\n'),
            ];
        })
        .join('\n\n');
