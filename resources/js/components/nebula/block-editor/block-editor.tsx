import '@blocknote/shadcn/style.css';

import type { Block, BlockNoteEditor, PartialBlock } from '@blocknote/core';
import { codeBlockOptions } from '@blocknote/code-block';
import { BlockNoteSchema, createCodeBlockSpec } from '@blocknote/core';
import { useCreateBlockNote } from '@blocknote/react';
import { BlockNoteView } from '@blocknote/shadcn';
import axios from 'axios';
import { useEffect, useRef, useState } from 'react';

import { cn } from '@/lib/utils';
import { isBareUrl } from '../link-preview/utils';
import { EditorToolbar } from './editor-toolbar';
import { linkPreviewBlock } from './link-preview-block';

interface Props {
    initialContent?: PartialBlock[] | null;
    editable?: boolean;
    onChange?: (blocks: Block[]) => void;
    // exposes the underlying editor once, e.g. so the parent can export to PDF.
    onEditorReady?: (editor: BlockNoteEditor) => void;
    // page: render a full-height, centered "page" (document) layout.
    page?: boolean;
    // toolbar: show the persistent top formatting toolbar (page mode only).
    toolbar?: boolean;
    className?: string;
}

// uploads pasted/inserted files through the shared media endpoint and returns the
// resolved url so BlockNote can reference it.
const uploadFile = async (file: File): Promise<string> => {
    const form = new FormData();
    form.append('file', file);
    const { data } = await axios.post('/dashboard/media/upload', form);

    return data.url as string;
};

// existing documents can hold malformed inline content - most often a text node whose
// `text` is null, which makes BlockNote crash on `text.split` while building the doc.
// deep-clean the content so a single bad node can never break the whole editor.
function sanitizeContent<T>(value: T): T {
    if (Array.isArray(value)) return value.map(sanitizeContent) as T;
    if (value && typeof value === 'object') {
        const next: Record<string, unknown> = {};
        for (const [key, val] of Object.entries(value)) next[key] = sanitizeContent(val);
        if (next.type === 'text' && typeof next.text !== 'string') next.text = '';
        return next as T;
    }
    return value;
}

// BlockNote rejects an empty array; pass undefined for a blank document.
function safeInitialContent(blocks?: PartialBlock[] | null): PartialBlock[] | undefined {
    if (!blocks || blocks.length === 0) return undefined;
    return sanitizeContent(blocks);
}

// default schema ships code blocks without a highlighter; swap in the shiki-backed
// spec from @blocknote/code-block to get syntax highlighting + language picker.
const schema = BlockNoteSchema.create().extend({
    blockSpecs: {
        codeBlock: createCodeBlockSpec(codeBlockOptions),
        linkPreview: linkPreviewBlock,
    },
});

const isDarkMode = () =>
    typeof document !== 'undefined' && document.documentElement.classList.contains('dark');

// tracks the app's light/dark class so the editor re-themes when the user toggles it.
function useColorScheme(): 'light' | 'dark' {
    const [dark, setDark] = useState(isDarkMode);

    useEffect(() => {
        const el = document.documentElement;
        const observer = new MutationObserver(() => setDark(el.classList.contains('dark')));
        observer.observe(el, { attributes: true, attributeFilter: ['class'] });
        return () => observer.disconnect();
    }, []);

    return dark ? 'dark' : 'light';
}

export function BlockEditor({ initialContent, editable = true, onChange, onEditorReady, page = false, toolbar = false, className }: Props) {
    const editor = useCreateBlockNote({
        initialContent: safeInitialContent(initialContent),
        uploadFile,
        schema,
        // a url pasted on its own empty line unfurls into a preview block; anything
        // else falls through to blocknote's normal paste handling.
        pasteHandler: ({ event, editor, defaultPasteHandler }) => {
            const text = event.clipboardData?.getData('text/plain').trim() ?? '';
            const current = editor.getTextCursorPosition().block;
            const empty = current.type === 'paragraph' && Array.isArray(current.content) && current.content.length === 0;

            if (isBareUrl(text) && empty) {
                editor.replaceBlocks(
                    [current],
                    [{ type: 'linkPreview', props: { url: text } }, { type: 'paragraph' }],
                );
                return true;
            }

            return defaultPasteHandler();
        },
    });

    const theme = useColorScheme();

    // consumers (pdf export, toolbar) use the default editor type; our schema just
    // adds blocks, so expose it as the base type at those boundaries.
    const baseEditor = editor as unknown as BlockNoteEditor;

    const readyRef = useRef(false);
    useEffect(() => {
        if (editor && !readyRef.current) {
            readyRef.current = true;
            onEditorReady?.(baseEditor);
        }
    }, [editor, baseEditor, onEditorReady]);

    const view = (
        <BlockNoteView
            editor={editor}
            editable={editable}
            theme={theme}
            formattingToolbar={toolbar ? false : undefined}
            onChange={() => onChange?.(baseEditor.document)}
            className={cn(!page && 'min-h-40', !page && className)}
        />
    );

    if (!page) {
        return view;
    }

    // google-docs style: full-width chrome with a centered, letter-width page for the
    // text. canvas is a neutral surface; the page is a crisp bordered sheet.
    return (
        <div className={cn('flex min-h-0 flex-1 flex-col', className)}>
            {toolbar && editable && (
                <EditorToolbar editor={baseEditor} className="sticky top-0 z-10 shrink-0 border-b bg-background" />
            )}
            <div className="min-h-0 flex-1 overflow-y-auto bg-[#ffffff] dark:bg-[#1f1f1f]">
                {/* 820px inner content + 2 * 2.75rem editor padding */}
                <div className="bn-page mx-auto my-8 w-full max-w-[908px] py-16">
                    {view}
                </div>
            </div>
        </div>
    );
}
