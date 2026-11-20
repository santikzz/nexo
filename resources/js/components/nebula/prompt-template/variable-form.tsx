import { Braces, CaseSensitive, Astroid } from 'lucide-react';

import { SearchableSelect } from '@/components/nebula/searchable-select';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';

import type { Fill, Fills, ReferencablePrompt } from './template';

interface Props {
    variables: string[];
    fills: Fills;
    prompts: ReferencablePrompt[];
    onChange: (name: string, fill: Fill) => void;
}

export function VariableForm({ variables, fills, prompts, onChange }: Props) {
    if (variables.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center gap-2 py-12 text-center text-muted-foreground">
                <Braces className="size-8 opacity-50" />
                <p className="text-sm">{t('prompts:no_variables')}</p>
            </div>
        );
    }

    const promptOptions = prompts.map((p) => ({ label: p.title, value: p.uuid }));

    return (
        <div className="space-y-5">
            {variables.map((name) => {
                const fill = fills[name] ?? { mode: 'text', text: '' };

                return (
                    <div key={name} className="space-y-2 border rounded-md overflow-hidden dark:bg-input bg-transparent">
                        <Tabs
                            value={fill.mode}
                            onValueChange={(mode) =>
                                onChange(name, mode === 'text' ? { mode: 'text', text: '' } : { mode: 'prompt', promptUuid: '' })
                            }
                        >
                            <div className="flex items-center justify-between gap-2 border-b pl-2 dark:bg-background bg-muted">
                                <Label className="font-mono">{`{{${name}}}`}</Label>
                                <TabsList className="h-8 bg-transparent shadow-none border-none">
                                    <TabsTrigger value="text" className="text-xs">
                                        <CaseSensitive />
                                        {t('prompts:mode_text')}
                                    </TabsTrigger>
                                    <TabsTrigger value="prompt" className="text-xs">
                                        <Astroid />
                                        {t('prompts:mode_prompt')}
                                    </TabsTrigger>
                                </TabsList>
                            </div>
                            <TabsContent value="text">
                                <Textarea
                                    value={fill.mode === 'text' ? fill.text : ''}
                                    onChange={(e) => onChange(name, { mode: 'text', text: e.target.value })}
                                    placeholder={t('prompts:variable_placeholder')}
                                    className="min-h-[100px] py-0 px-2 rounded-none border-0 ring-0 focus-visible:ring-0 dark:bg-transparent"
                                />
                            </TabsContent>
                            <TabsContent value="prompt" className="p-2">  
                                <SearchableSelect
                                    options={promptOptions}
                                    value={fill.mode === 'prompt' ? fill.promptUuid : ''}
                                    onValueChange={(promptUuid) => onChange(name, { mode: 'prompt', promptUuid })}
                                    placeholder={t('prompts:select_prompt')}
                                    searchPlaceholder={t('prompts:search_placeholder')}
                                    emptyText={t('prompts:no_prompts')}
                                />
                            </TabsContent>
                        </Tabs>
                    </div>
                );
            })}
        </div>
    );
}
