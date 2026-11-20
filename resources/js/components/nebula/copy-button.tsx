import { Check, Copy } from 'lucide-react';
import { useState } from 'react';

import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn } from '@/lib/utils';

interface Props {
    value: string;
    children?: React.ReactNode;
    className?: string;
}

// inline copy-to-clipboard host: renders its label (underlined on hover) plus a
// clipboard icon, copies `value`, and shows a "copied" tooltip for a moment.
export function CopyButton({ value, children, className }: Props) {
    
    const [, copy] = useClipboard();
    const [open, setOpen] = useState(false);
    const [copied, setCopied] = useState(false);

    const handleCopy = async () => {
        if (!(await copy(value))) return;
        setCopied(true);
        setTimeout(() => setCopied(false), 1500);
    };

    return (
        <Tooltip open={open || copied} onOpenChange={setOpen}>
            <TooltipTrigger asChild>
                <button
                    type="button"
                    onClick={handleCopy}
                    className={cn(
                        'group inline-flex items-center gap-1 text-muted-foreground transition-colors hover:text-foreground cursor-pointer',
                        className,
                    )}
                >
                    <span className="group-hover:underline">{children ?? value}</span>
                    {copied ? (
                        <Check className="size-3 text-emerald-500" />
                    ) : (
                        <Copy className="size-3 opacity-60 group-hover:opacity-100" />
                    )}
                </button>
            </TooltipTrigger>
            <TooltipContent>{copied ? t('common:copied') : t('common:copy')}</TooltipContent>
        </Tooltip>
    );
}
