import { Eye, EyeOff, SquarePen, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { CopyButton } from '@/components/nebula/copy-button';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import type { VaultItem } from './vault-item-dialog';

interface Props {
    item: VaultItem;
    onEdit: (item: VaultItem) => void;
    onDelete: (item: VaultItem) => void;
}

export function VaultItemRow({ item, onEdit, onDelete }: Props) {
    const [revealed, setRevealed] = useState(false);
    const isMultiline = item.content.includes('\n');

    return (
        <div className="group rounded-lg border bg-card transition-colors hover:border-border hover:bg-accent">
            <div className="flex items-center justify-between gap-3 px-4 py-3">
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium">{item.name}</p>
                    {!revealed && (
                        <p className="mt-0.5 font-mono text-sm tracking-widest text-muted-foreground select-none">
                            ••••••••••••
                        </p>
                    )}
                </div>

                <div className="flex shrink-0 items-center gap-0.5">
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-8 text-muted-foreground"
                                onClick={() => setRevealed((v) => !v)}
                            >
                                {revealed ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>{revealed ? t('vault:hide') : t('vault:reveal')}</TooltipContent>
                    </Tooltip>

                    <CopyButton value={item.content} className="size-8 justify-center rounded-md hover:bg-accent">
                        <span className="sr-only">{t('common:copy')}</span>
                    </CopyButton>

                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-8 text-muted-foreground"
                                onClick={() => onEdit(item)}
                            >
                                <SquarePen className="size-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>{t('common:edit')}</TooltipContent>
                    </Tooltip>

                    <ConfirmDeleteSimpleDialog
                        onConfirm={() => onDelete(item)}
                        title={t('vault:delete_item_title')}
                        description={t('vault:delete_item_description')}
                    >
                        <Button variant="ghost" size="icon" className="size-8 text-muted-foreground hover:text-destructive">
                            <Trash2 className="size-4" />
                        </Button>
                    </ConfirmDeleteSimpleDialog>
                </div>
            </div>

            {revealed && (
                <div className="border-t px-4 py-3">
                    {isMultiline ? (
                        <pre className="overflow-x-auto rounded-md bg-muted p-3 font-mono text-sm break-all whitespace-pre-wrap">
                            {item.content}
                        </pre>
                    ) : (
                        <code className="font-mono text-sm break-all">{item.content}</code>
                    )}
                </div>
            )}
        </div>
    );
}
