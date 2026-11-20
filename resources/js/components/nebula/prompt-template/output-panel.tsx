import { useEffect, useState } from 'react';

import { CopyButton } from '@/components/nebula/copy-button';
import { Markdown } from '@/components/nebula/markdown';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { CaseSensitive, FileCodeIcon } from 'lucide-react';

interface Props {
    // live-rendered output from the template + variable values.
    output: string;
}

// shows the rendered prompt. raw view is editable for last-minute tweaks; those manual
// edits are kept until the variables change again (which re-renders from the template).
export function OutputPanel({ output }: Props) {
    const [manual, setManual] = useState<string | null>(null);

    useEffect(() => {
        setManual(null);
    }, [output]);

    const value = manual ?? output;
    const edited = manual !== null;

    return (
        <Tabs defaultValue="raw" className="flex h-full min-h-0 flex-col gap-3">

            <div className="flex items-center justify-between gap-2 bg-background px-4 pt-4">
                <div className="flex items-center gap-3">
                    {edited && <Badge variant="secondary">{t('prompts:edited')}</Badge>}
                    <CopyButton value={value}>{t('common:copy')}</CopyButton>
                </div>
                <TabsList>
                    <TabsTrigger value="raw">
                        <CaseSensitive />
                        {t('prompts:raw')}
                    </TabsTrigger>
                    <TabsTrigger value="preview">
                        <FileCodeIcon />
                        {t('prompts:preview')}
                    </TabsTrigger>
                </TabsList>
            </div>

            <TabsContent value="raw" className="mt-0 min-h-0 flex-1 bg-muted p-4">
                <Textarea
                    value={value}
                    onChange={(e) => setManual(e.target.value)}
                    className="h-full resize-none border-0 bg-transparent px-0 font-mono text-sm shadow-none focus-visible:ring-0 dark:bg-transparent"
                />
            </TabsContent>

            <TabsContent value="preview" className="mt-0 min-h-0 flex-1 overflow-auto bg-input p-4">
                <Markdown className="[&>*:first-child]:mt-0">{value}</Markdown>
            </TabsContent>
        </Tabs>
    );
}
