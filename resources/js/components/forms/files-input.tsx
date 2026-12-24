import axios from 'axios';
import { FileText, Loader2, Upload, X } from 'lucide-react';
import { useRef, useState } from 'react';

import { Button } from '@/components/ui/button';

import { type FileAnswer, formatSize } from './types';

interface Props {
    token: string;
    questionId: string;
    value: FileAnswer[] | undefined;
    // gets a function: several uploads can finish while the list on screen is old
    onChange: (update: (files: FileAnswer[]) => FileAnswer[]) => void;
}

// mirrors PublicFormController (types, 20 MB) and ClientForm::FILES_PER_QUESTION
const ACCEPT = '.jpg,.jpeg,.png,.webp,.gif,.svg,.heic,.heif,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.mp4,.mov';
const MAX_FILES = 10;
const MAX_MB = 20;

// each file uploads on its own as soon as it is picked
export function FilesInput({ token, questionId, value = [], onChange }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(0);
    const [errors, setErrors] = useState<string[]>([]);
    const room = MAX_FILES - value.length - uploading;

    const upload = async (picked: File[]) => {
        const files = picked.slice(0, Math.max(0, room));
        const failed = picked.length > files.length ? [t('forms:files_too_many', { max: MAX_FILES })] : [];
        setErrors(failed);
        setUploading((count) => count + files.length);

        for (const file of files) {
            try {
                if (file.size > MAX_MB * 1024 * 1024) throw new Error('too big');

                const body = new FormData();
                body.append('question', questionId);
                body.append('file', file);
                const { data } = await axios.post<FileAnswer>(`/f/${token}/files`, body);
                onChange((current) => [...current, data]);
            } catch {
                failed.push(t('forms:file_failed', { name: file.name, max: MAX_MB }));
                setErrors([...failed]);
            } finally {
                setUploading((count) => count - 1);
            }
        }
    };

    const remove = async (file: FileAnswer) => {
        try {
            await axios.delete(`/f/${token}/files/${file.id}`);
            onChange((current) => current.filter((item) => item.id !== file.id));
            setErrors([]);
        } catch {
            setErrors([t('forms:file_delete_failed', { name: file.name })]);
        }
    };

    return (
        <div className="space-y-2">
            {value.map((file) => (
                <div key={file.id} className="flex items-center gap-3 rounded-md border px-3 py-2 text-sm">
                    <FileText className="size-4 shrink-0 text-muted-foreground" />
                    <span className="min-w-0 flex-1 truncate">{file.name}</span>
                    <span className="text-xs text-muted-foreground">{formatSize(file.size)}</span>
                    <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={t('common:delete')} onClick={() => remove(file)}>
                        <X className="size-4" />
                    </Button>
                </div>
            ))}

            <Button type="button" variant="outline" onClick={() => input.current?.click()} disabled={uploading > 0 || room <= 0}>
                {uploading > 0 ? <Loader2 className="size-4 animate-spin" /> : <Upload className="size-4" />}
                {uploading > 0 ? t('forms:files_uploading') : t('forms:files_add')}
            </Button>
            <p className="text-xs text-muted-foreground">{t('forms:files_hint', { max: MAX_FILES, size: MAX_MB })}</p>
            {errors.map((error) => (
                <p key={error} role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            ))}

            <input
                ref={input}
                type="file"
                multiple
                accept={ACCEPT}
                className="hidden"
                onChange={(event) => {
                    upload(Array.from(event.target.files ?? []));
                    event.target.value = '';
                }}
            />
        </div>
    );
}
