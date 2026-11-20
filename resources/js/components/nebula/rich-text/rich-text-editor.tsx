import { Separator } from '@/components/ui/separator';
import { Toggle } from '@/components/ui/toggle';
import { cn } from '@/lib/utils';
import { Image } from '@tiptap/extension-image';
import { Placeholder } from '@tiptap/extension-placeholder';
import { Table } from '@tiptap/extension-table';
import { TableCell } from '@tiptap/extension-table-cell';
import { TableHeader } from '@tiptap/extension-table-header';
import { TableRow } from '@tiptap/extension-table-row';
import { EditorContent, useEditor, useEditorState, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import axios from 'axios';
import { isBareUrl } from '../link-preview/utils';
import { LinkPreview } from './link-preview-node';
import {
    Bold,
    Code,
    Heading1,
    Heading2,
    Heading3,
    ImageIcon,
    Italic,
    Link as LinkIcon,
    List,
    ListOrdered,
    Quote,
    Redo,
    Strikethrough,
    Table as TableIcon,
    Undo,
} from 'lucide-react';
import { useEffect, useMemo, useRef } from 'react';

interface Props {
    value: string;
    onChange: (html: string) => void;
    placeholder?: string;
    className?: string;
}

// pulls image files out of a paste/drop transfer, ignoring non-image content.
const imageFiles = (data: DataTransfer | null): File[] =>
    data ? Array.from(data.files).filter((file) => file.type.startsWith('image/')) : [];

// true when the caret sits in an empty block, so we don't unfurl mid-sentence.
const inEmptyBlock = (editor: Editor): boolean =>
    editor.state.selection.empty && editor.state.selection.$from.parent.content.size === 0;

export function RichTextEditor({ value, onChange, placeholder, className }: Props) {
    const fileInput = useRef<HTMLInputElement>(null);

    const extensions = useMemo(
        () => [
            StarterKit.configure({
                link: {
                    openOnClick: false,
                    HTMLAttributes: { rel: 'noopener noreferrer', target: '_blank' },
                },
            }),
            Image.configure({ inline: false }),
            // cast bridges a duplicate @tiptap/core in the tree: LinkPreview is built
            // against a structurally identical but nominally distinct core copy.
            LinkPreview as unknown as typeof Image,
            Placeholder.configure({ placeholder: placeholder ?? '' }),
            Table.configure({ resizable: true }),
            TableRow,
            TableHeader,
            TableCell,
        ],
        [placeholder],
    );

    const editor = useEditor({
        extensions,
        content: value,
        immediatelyRender: false,
        editorProps: {
            attributes: {
                class: 'prose prose-sm max-w-none dark:prose-invert prose-img:rounded-md focus:outline-none min-h-40 h-full px-3 py-2',
            },
            // pasted/dropped images carry a temporary blob:/external src that this page
            // can't load (broken icon). intercept the raw files and upload them instead.
            handlePaste: (_view, event) => {
                const files = imageFiles(event.clipboardData);
                if (files.length > 0) {
                    event.preventDefault();
                    files.forEach(uploadImage);
                    return true;
                }

                const text = event.clipboardData?.getData('text/plain').trim() ?? '';
                if (editor && isBareUrl(text) && inEmptyBlock(editor)) {
                    event.preventDefault();
                    editor
                        .chain()
                        .focus()
                        .insertContent([{ type: 'linkPreview', attrs: { url: text } }, { type: 'paragraph' }])
                        .run();
                    return true;
                }

                return false;
            },
            handleDrop: (_view, event, _slice, moved) => {
                if (moved) return false;
                const files = imageFiles(event.dataTransfer);
                if (files.length === 0) return false;
                event.preventDefault();
                files.forEach(uploadImage);
                return true;
            },
        },
        onUpdate: ({ editor }) => onChange(editor.getHTML()),
    });

    // keep editor in sync when the parent resets the value (e.g. dialog reopens)
    useEffect(() => {
        if (editor && value !== editor.getHTML()) {
            editor.commands.setContent(value, { emitUpdate: false });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value, editor]);

    const uploadImage = async (file: File) => {
        const form = new FormData();
        form.append('file', file);
        const { data } = await axios.post('/dashboard/media/upload', form);
        editor?.chain().focus().setImage({ src: data.url }).run();
    };

    const onPickImage = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) uploadImage(file);
        e.target.value = '';
    };

    if (!editor) return null;

    return (
        <div className={cn('flex flex-col rounded-md border bg-background', className)}>
            <Toolbar editor={editor} onImageClick={() => fileInput.current?.click()} />
            <Separator />
            <EditorContent editor={editor} className="min-h-0 flex-1 overflow-y-auto" />
            <input ref={fileInput} type="file" accept="image/*" hidden onChange={onPickImage} />
        </div>
    );
}

function Toolbar({ editor, onImageClick }: { editor: Editor; onImageClick: () => void }) {
    const state = useEditorState({
        editor,
        selector: ({ editor }) => ({
            bold: editor.isActive('bold'),
            italic: editor.isActive('italic'),
            strike: editor.isActive('strike'),
            code: editor.isActive('code'),
            h1: editor.isActive('heading', { level: 1 }),
            h2: editor.isActive('heading', { level: 2 }),
            h3: editor.isActive('heading', { level: 3 }),
            bulletList: editor.isActive('bulletList'),
            orderedList: editor.isActive('orderedList'),
            blockquote: editor.isActive('blockquote'),
            link: editor.isActive('link'),
            canUndo: editor.can().undo(),
            canRedo: editor.can().redo(),
        }),
    });

    const toggleLink = () => {
        if (state.link) {
            editor.chain().focus().unsetLink().run();
            return;
        }
        const url = window.prompt(t('rich_text:link_prompt')) ?? '';
        if (url) editor.chain().focus().setLink({ href: url }).run();
    };

    return (
        <div className="flex flex-wrap items-center gap-0.5 p-1.5">
            <Btn icon={Undo} label={t('rich_text:undo')} disabled={!state.canUndo} onClick={() => editor.chain().focus().undo().run()} />
            <Btn icon={Redo} label={t('rich_text:redo')} disabled={!state.canRedo} onClick={() => editor.chain().focus().redo().run()} />
            <Sep />
            <Btn icon={Bold} label={t('rich_text:bold')} active={state.bold} onClick={() => editor.chain().focus().toggleBold().run()} />
            <Btn icon={Italic} label={t('rich_text:italic')} active={state.italic} onClick={() => editor.chain().focus().toggleItalic().run()} />
            <Btn icon={Strikethrough} label={t('rich_text:strike')} active={state.strike} onClick={() => editor.chain().focus().toggleStrike().run()} />
            <Btn icon={Code} label={t('rich_text:code')} active={state.code} onClick={() => editor.chain().focus().toggleCode().run()} />
            <Sep />
            <Btn icon={Heading1} label="H1" active={state.h1} onClick={() => editor.chain().focus().toggleHeading({ level: 1 }).run()} />
            <Btn icon={Heading2} label="H2" active={state.h2} onClick={() => editor.chain().focus().toggleHeading({ level: 2 }).run()} />
            <Btn icon={Heading3} label="H3" active={state.h3} onClick={() => editor.chain().focus().toggleHeading({ level: 3 }).run()} />
            <Sep />
            <Btn icon={List} label={t('rich_text:bullet_list')} active={state.bulletList} onClick={() => editor.chain().focus().toggleBulletList().run()} />
            <Btn icon={ListOrdered} label={t('rich_text:ordered_list')} active={state.orderedList} onClick={() => editor.chain().focus().toggleOrderedList().run()} />
            <Btn icon={Quote} label={t('rich_text:blockquote')} active={state.blockquote} onClick={() => editor.chain().focus().toggleBlockquote().run()} />
            <Sep />
            <Btn icon={LinkIcon} label={t('rich_text:link')} active={state.link} onClick={toggleLink} />
            <Btn icon={ImageIcon} label={t('rich_text:image')} onClick={onImageClick} />
            <Btn
                icon={TableIcon}
                label={t('rich_text:table')}
                onClick={() => editor.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run()}
            />
        </div>
    );
}

function Btn({
    icon: Icon,
    label,
    active,
    disabled,
    onClick,
}: {
    icon: typeof Bold;
    label: string;
    active?: boolean;
    disabled?: boolean;
    onClick: () => void;
}) {
    return (
        <Toggle
            size="sm"
            pressed={active}
            disabled={disabled}
            onPressedChange={onClick}
            aria-label={label}
            title={label}
            className="size-8 p-0"
        >
            <Icon className="size-4" />
        </Toggle>
    );
}

function Sep() {
    return <Separator orientation="vertical" className="mx-0.5 h-6" />;
}
