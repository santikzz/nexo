import type { BlockNoteEditor } from '@blocknote/core';
import {
    AlignCenter,
    AlignJustify,
    AlignLeft,
    AlignRight,
    Baseline,
    Bold,
    Code,
    Heading1,
    Heading2,
    Heading3,
    IndentDecrease,
    IndentIncrease,
    Italic,
    Link as LinkIcon,
    List,
    ListChecks,
    ListOrdered,
    Quote,
    Redo2,
    Strikethrough,
    Text as TextIcon,
    Underline,
    Undo2,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Toggle } from '@/components/ui/toggle';
import { cn } from '@/lib/utils';

interface Props {
    editor: BlockNoteEditor;
    className?: string;
}

interface ActiveState {
    styles: { bold?: boolean; italic?: boolean; underline?: boolean; strike?: boolean; code?: boolean; textColor?: string; backgroundColor?: string };
    blockType: string;
    alignment: string;
}

// block types offered in the block-type dropdown. value is the dropdown key; type/props
// drive editor.updateBlock.
const BLOCK_TYPES: { value: string; icon: typeof TextIcon; labelKey: string; type: string; props?: Record<string, unknown> }[] = [
    { value: 'paragraph', icon: TextIcon, labelKey: 'documents:paragraph', type: 'paragraph' },
    { value: 'heading-1', icon: Heading1, labelKey: 'documents:heading_1', type: 'heading', props: { level: 1 } },
    { value: 'heading-2', icon: Heading2, labelKey: 'documents:heading_2', type: 'heading', props: { level: 2 } },
    { value: 'heading-3', icon: Heading3, labelKey: 'documents:heading_3', type: 'heading', props: { level: 3 } },
    { value: 'bulletListItem', icon: List, labelKey: 'rich_text:bullet_list', type: 'bulletListItem' },
    { value: 'numberedListItem', icon: ListOrdered, labelKey: 'rich_text:ordered_list', type: 'numberedListItem' },
    { value: 'checkListItem', icon: ListChecks, labelKey: 'documents:check_list', type: 'checkListItem' },
    { value: 'quote', icon: Quote, labelKey: 'rich_text:blockquote', type: 'quote' },
];

// notion-style palette; the swatch colour is cosmetic, the name is what BlockNote stores.
const TEXT_COLORS = [
    { name: 'default', hex: 'currentColor' },
    { name: 'gray', hex: '#9b9a97' },
    { name: 'brown', hex: '#64473a' },
    { name: 'red', hex: '#e03e3e' },
    { name: 'orange', hex: '#d9730d' },
    { name: 'yellow', hex: '#dfab01' },
    { name: 'green', hex: '#4d6461' },
    { name: 'blue', hex: '#0b6e99' },
    { name: 'purple', hex: '#6940a5' },
    { name: 'pink', hex: '#ad1a72' },
];

const BG_COLORS = [
    { name: 'default', hex: 'transparent' },
    { name: 'gray', hex: '#ebeced' },
    { name: 'brown', hex: '#e9e5e3' },
    { name: 'red', hex: '#fbe4e4' },
    { name: 'orange', hex: '#faebdd' },
    { name: 'yellow', hex: '#fbf3db' },
    { name: 'green', hex: '#ddedea' },
    { name: 'blue', hex: '#ddebf1' },
    { name: 'purple', hex: '#eae4f2' },
    { name: 'pink', hex: '#f4dfeb' },
];

const ALIGNMENTS: { value: 'left' | 'center' | 'right' | 'justify'; icon: typeof AlignLeft; labelKey: string }[] = [
    { value: 'left', icon: AlignLeft, labelKey: 'documents:align_left' },
    { value: 'center', icon: AlignCenter, labelKey: 'documents:align_center' },
    { value: 'right', icon: AlignRight, labelKey: 'documents:align_right' },
    { value: 'justify', icon: AlignJustify, labelKey: 'documents:align_justify' },
];

function readActive(editor: BlockNoteEditor): ActiveState {
    try {
        const styles = editor.getActiveStyles();
        const block = editor.getTextCursorPosition().block;
        const props = block.props as { level?: number; textAlignment?: string };
        const blockType = block.type === 'heading' ? `heading-${props.level}` : block.type;
        return { styles, blockType, alignment: props.textAlignment ?? 'left' };
    } catch {
        return { styles: {}, blockType: 'paragraph', alignment: 'left' };
    }
}

export function EditorToolbar({ editor, className }: Props) {
    const [active, setActive] = useState<ActiveState>(() => readActive(editor));
    const refresh = useCallback(() => setActive(readActive(editor)), [editor]);

    useEffect(() => {
        document.addEventListener('selectionchange', refresh);
        return () => document.removeEventListener('selectionchange', refresh);
    }, [refresh]);

    const toggleStyle = (style: 'bold' | 'italic' | 'underline' | 'strike' | 'code') => {
        editor.toggleStyles({ [style]: true });
        editor.focus();
        refresh();
    };

    const setBlockType = (value: string) => {
        const target = BLOCK_TYPES.find((b) => b.value === value);
        if (!target) return;
        editor.updateBlock(editor.getTextCursorPosition().block, { type: target.type, props: target.props ?? {} } as never);
        editor.focus();
        refresh();
    };

    const setAlignment = (value: 'left' | 'center' | 'right' | 'justify') => {
        editor.updateBlock(editor.getTextCursorPosition().block, { props: { textAlignment: value } } as never);
        editor.focus();
        refresh();
    };

    const indent = (dir: 'in' | 'out') => {
        if (dir === 'in') editor.nestBlock();
        else editor.unnestBlock();
        editor.focus();
        refresh();
    };

    const addLink = () => {
        const url = window.prompt(t('rich_text:link_prompt')) ?? '';
        if (url) {
            editor.createLink(url);
            editor.focus();
        }
    };

    return (
        <div className={cn('flex flex-wrap items-center gap-0.5 px-3 py-1.5', className)}>
            <Btn icon={Undo2} label={t('rich_text:undo')} onClick={() => history(editor, 'undo', refresh)} />
            <Btn icon={Redo2} label={t('rich_text:redo')} onClick={() => history(editor, 'redo', refresh)} />
            <Sep />

            <Select value={BLOCK_TYPES.some((b) => b.value === active.blockType) ? active.blockType : 'paragraph'} onValueChange={setBlockType}>
                <SelectTrigger className="h-8 border-none bg-transparent shadow-none w-[150px]">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {BLOCK_TYPES.map((block) => (
                        <SelectItem key={block.value} value={block.value}>
                            <block.icon className="size-4 text-muted-foreground" />
                            {t(block.labelKey)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <Sep />

            <Btn icon={Bold} label={t('rich_text:bold')} active={active.styles.bold} onClick={() => toggleStyle('bold')} />
            <Btn icon={Italic} label={t('rich_text:italic')} active={active.styles.italic} onClick={() => toggleStyle('italic')} />
            <Btn icon={Underline} label={t('documents:underline')} active={active.styles.underline} onClick={() => toggleStyle('underline')} />
            <Btn icon={Strikethrough} label={t('rich_text:strike')} active={active.styles.strike} onClick={() => toggleStyle('strike')} />
            <Btn icon={Code} label={t('rich_text:code')} active={active.styles.code} onClick={() => toggleStyle('code')} />
            <ColorPicker editor={editor} active={active} refresh={refresh} />
            <Sep />

            {ALIGNMENTS.map((align) => (
                <Btn key={align.value} icon={align.icon} label={t(align.labelKey)} active={active.alignment === align.value} onClick={() => setAlignment(align.value)} />
            ))}
            <Sep />

            <Btn icon={IndentDecrease} label={t('documents:outdent')} onClick={() => indent('out')} />
            <Btn icon={IndentIncrease} label={t('documents:indent')} onClick={() => indent('in')} />
            <Btn icon={LinkIcon} label={t('rich_text:link')} onClick={addLink} />
        </div>
    );
}

function ColorPicker({ editor, active, refresh }: { editor: BlockNoteEditor; active: ActiveState; refresh: () => void }) {
    const apply = (kind: 'textColor' | 'backgroundColor', name: string) => {
        editor.addStyles({ [kind]: name });
        editor.focus();
        refresh();
    };

    const current = (kind: 'textColor' | 'backgroundColor', name: string) => (active.styles[kind] ?? 'default') === name;

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Toggle size="sm" aria-label={t('documents:color')} title={t('documents:color')} className="size-8 p-0">
                    <Baseline className="size-4" />
                </Toggle>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-auto space-y-3 p-3">
                <Swatches label={t('documents:text_color')} colors={TEXT_COLORS} isCurrent={(c) => current('textColor', c)} onPick={(c) => apply('textColor', c)} mode="text" />
                <Swatches label={t('documents:highlight')} colors={BG_COLORS} isCurrent={(c) => current('backgroundColor', c)} onPick={(c) => apply('backgroundColor', c)} mode="bg" />
            </PopoverContent>
        </Popover>
    );
}

function Swatches({
    label,
    colors,
    isCurrent,
    onPick,
    mode,
}: {
    label: string;
    colors: { name: string; hex: string }[];
    isCurrent: (name: string) => boolean;
    onPick: (name: string) => void;
    mode: 'text' | 'bg';
}) {
    return (
        <div className="space-y-1.5">
            <p className="text-xs font-medium text-muted-foreground">{label}</p>
            <div className="grid grid-cols-5 gap-1">
                {colors.map((color) => (
                    <button
                        key={color.name}
                        type="button"
                        title={color.name}
                        onClick={() => onPick(color.name)}
                        className={cn(
                            'flex size-7 items-center justify-center rounded border text-sm font-semibold',
                            isCurrent(color.name) ? 'ring-2 ring-ring' : 'hover:bg-accent',
                        )}
                        style={mode === 'bg' ? { backgroundColor: color.hex } : { color: color.hex }}
                    >
                        A
                    </button>
                ))}
            </div>
        </div>
    );
}

// undo/redo are present on the BlockNote editor; kept optional so a version mismatch
// degrades to a no-op rather than crashing.
function history(editor: BlockNoteEditor, action: 'undo' | 'redo', refresh: () => void) {
    const fn = (editor as unknown as Record<string, () => void>)[action];
    if (typeof fn === 'function') {
        fn.call(editor);
        refresh();
    }
}

function Btn({ icon: Icon, label, active, onClick }: { icon: typeof Bold; label: string; active?: boolean; onClick: () => void }) {
    return (
        <Toggle size="sm" pressed={active} onPressedChange={onClick} aria-label={label} title={label} className="size-8 p-0">
            <Icon className="size-4" />
        </Toggle>
    );
}

function Sep() {
    return <Separator orientation="vertical" className="mx-0.5 h-6" />;
}
