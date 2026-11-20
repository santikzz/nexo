import { BookOpen, Check, Copy, Download } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn } from '@/lib/utils';

export interface ApiUrls {
    mcp: string;
    api: string;
    docs: string;
    skill: string;
}

const AGENTS = [
    { key: 'claude', label: 'Claude Code' },
    { key: 'codex', label: 'Codex' },
    { key: 'cursor', label: 'Cursor' },
    { key: 'hermes', label: 'Hermes' },
    { key: 'rest', label: 'REST' },
] as const;

type Agent = (typeof AGENTS)[number]['key'];

// every snippet reads the token from NEXO_TOKEN, so it never lands in a shared file
function snippet(agent: Agent, urls: ApiUrls): string {
    switch (agent) {
        case 'claude':
            return `claude mcp add --transport http --scope user nexo ${urls.mcp} \\\n  --header "Authorization: Bearer $NEXO_TOKEN"`;
        case 'codex':
            return `[mcp_servers.nexo]\nurl = "${urls.mcp}"\nbearer_token_env_var = "NEXO_TOKEN"`;
        case 'cursor':
            return JSON.stringify(
                { mcpServers: { nexo: { url: urls.mcp, headers: { Authorization: 'Bearer ${env:NEXO_TOKEN}' } } } },
                null,
                2,
            );
        case 'hermes':
            return `mcp_servers:\n  nexo:\n    url: "${urls.mcp}"\n    headers:\n      Authorization: "Bearer \${NEXO_TOKEN}"`;
        case 'rest':
            return `curl -H "Authorization: Bearer $NEXO_TOKEN" ${urls.api}/me`;
    }
}

// copies a value and confirms it for a moment; with a label it is a full button
export function CopyAction({ value, label, className }: { value: string; label?: string; className?: string }) {
    const [, copy] = useClipboard();
    const [copied, setCopied] = useState(false);

    const onCopy = async () => {
        if (!(await copy(value))) return;
        setCopied(true);
        setTimeout(() => setCopied(false), 1500);
    };

    const Icon = copied ? Check : Copy;

    if (label) {
        return (
            <Button type="button" variant="outline" onClick={onCopy} className={cn('shrink-0', className)}>
                <Icon className={cn('size-4', copied && 'text-success')} />
                {copied ? t('settings:api.copied') : label}
            </Button>
        );
    }

    return (
        <Button type="button" variant="ghost" size="icon" onClick={onCopy} aria-label={copied ? t('settings:api.copied') : t('settings:api.copy')} className={className}>
            <Icon className={cn('size-4', copied && 'text-success')} />
        </Button>
    );
}

export function AgentSetup({ urls }: { urls: ApiUrls }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('settings:api.connect_title')}</CardTitle>
                <CardDescription>{t('settings:api.connect_description')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
                <div className="flex items-center gap-2 rounded-md border py-1 pr-1 pl-3">
                    <span className="shrink-0 text-[13px] font-semibold text-muted-foreground">{t('settings:api.mcp_url')}</span>
                    <code className="min-w-0 flex-1 truncate font-mono text-[13px]">{urls.mcp}</code>
                    <CopyAction value={urls.mcp} />
                </div>

                <Tabs defaultValue="claude">
                    <TabsList className="flex-wrap justify-start group-data-[orientation=horizontal]/tabs:h-auto">
                        {AGENTS.map((agent) => (
                            <TabsTrigger key={agent.key} value={agent.key} className="flex-none">
                                {agent.label}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                    {AGENTS.map((agent) => {
                        const code = snippet(agent.key, urls);
                        return (
                            <TabsContent key={agent.key} value={agent.key} className="space-y-1 pt-1">
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-xs text-muted-foreground">{t(`settings:api.setup_${agent.key}`)}</p>
                                    <CopyAction value={code} />
                                </div>
                                <pre className="overflow-x-auto rounded-md border bg-muted p-3 font-mono text-xs leading-relaxed">
                                    <code>{code}</code>
                                </pre>
                            </TabsContent>
                        );
                    })}
                </Tabs>

                <div className="space-y-3 border-t pt-4">
                    <p className="text-xs text-muted-foreground">{t('settings:api.skill_hint')}</p>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" asChild>
                            {/* a file download, not an inertia visit */}
                            <a href={urls.skill} download>
                                <Download className="size-4" />
                                {t('settings:api.skill')}
                            </a>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={urls.docs} target="_blank" rel="noreferrer">
                                <BookOpen className="size-4" />
                                {t('settings:api.docs')}
                            </a>
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
