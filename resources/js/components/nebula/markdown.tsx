import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';

import { cn } from '@/lib/utils';

interface Props {
    children: string;
    className?: string;
}

// renders markdown (GitHub-flavored) styled with the typography plugin's prose classes.
export function Markdown({ children, className }: Props) {
    return (
        <div className={cn('prose prose-sm dark:prose-invert max-w-none', className)}>
            <ReactMarkdown remarkPlugins={[remarkGfm]}>{children}</ReactMarkdown>
        </div>
    );
}
