import { closestCenter, DndContext, type DragEndEvent, PointerSensor, useSensor, useSensors } from '@dnd-kit/core';
import { arrayMove, rectSortingStrategy, SortableContext, useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import axios from 'axios';
import { FileText, ImagePlus, Loader2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import toast from 'react-hot-toast';

import { cn } from '@/lib/utils';

import type { PublicationMedia } from '../types';

interface Props {
    projectUuid: string;
    value: PublicationMedia[];
    onChange: (media: PublicationMedia[]) => void;
    max: number;
    // what the type takes: photos and videos, one video (reel) or one pdf (document)
    kind?: 'any' | 'video' | 'document';
}

const ACCEPT_IMAGES = 'image/jpeg,image/png,image/webp';
const ACCEPT_VIDEOS = 'video/mp4,video/quicktime';

const ACCEPT: Record<NonNullable<Props['kind']>, string> = {
    any: `${ACCEPT_IMAGES},${ACCEPT_VIDEOS}`,
    video: ACCEPT_VIDEOS,
    document: 'application/pdf',
};

const HINT: Record<NonNullable<Props['kind']>, string> = {
    any: 'marketing:composer_media_hint',
    video: 'marketing:composer_media_hint_video',
    document: 'marketing:composer_media_hint_document',
};

// uploads each file on its own as soon as it is picked; the form only keeps the paths.
// the order is the carousel order and can be dragged.
export function MediaPicker({ projectUuid, value, onChange, max, kind = 'any' }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(0);
    const [dragOver, setDragOver] = useState(false);
    const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 5 } }));

    const room = max - value.length - uploading;

    const upload = async (files: File[]) => {
        const picked = files.slice(0, Math.max(0, room));
        if (files.length > picked.length) toast.error(t('marketing:composer_too_many', { max }));
        if (picked.length === 0) return;

        setUploading((count) => count + picked.length);
        let media = value;

        // one at a time keeps the chosen order and a slow video from blocking the rest
        for (const file of picked) {
            try {
                const form = new FormData();
                form.append('file', file);
                const { data } = await axios.post<PublicationMedia>(`/dashboard/projects/${projectUuid}/marketing/media`, form);
                media = [...media, data];
                onChange(media);
            } catch (error) {
                const message = axios.isAxiosError(error) ? error.response?.data?.errors?.file?.[0] : null;
                toast.error(message ? `${file.name}: ${t(message)}` : t('marketing:composer_upload_failed', { name: file.name }));
            } finally {
                setUploading((count) => count - 1);
            }
        }
    };

    const onDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) return;
        const from = value.findIndex((item) => item.path === active.id);
        const to = value.findIndex((item) => item.path === over.id);
        onChange(arrayMove(value, from, to));
    };

    return (
        <div className="space-y-2">
            <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
                <SortableContext items={value.map((item) => item.path)} strategy={rectSortingStrategy}>
                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
                        {value.map((item, index) => (
                            <MediaTile
                                key={item.path}
                                item={item}
                                index={index}
                                onRemove={() => onChange(value.filter((other) => other.path !== item.path))}
                            />
                        ))}

                        {Array.from({ length: uploading }, (_, index) => (
                            <div key={`uploading-${index}`} className="flex aspect-square items-center justify-center rounded-md border bg-muted">
                                <Loader2 className="size-5 animate-spin text-muted-foreground" />
                            </div>
                        ))}

                        {room > 0 && (
                            <button
                                type="button"
                                onClick={() => input.current?.click()}
                                onDragOver={(event) => {
                                    event.preventDefault();
                                    setDragOver(true);
                                }}
                                onDragLeave={() => setDragOver(false)}
                                onDrop={(event) => {
                                    event.preventDefault();
                                    setDragOver(false);
                                    upload(Array.from(event.dataTransfer.files));
                                }}
                                className={cn(
                                    'flex aspect-square flex-col items-center justify-center gap-1 rounded-md border border-dashed text-xs text-muted-foreground transition-colors hover:bg-muted',
                                    dragOver && 'border-primary bg-muted',
                                )}
                            >
                                <ImagePlus className="size-5" />
                                {t('marketing:composer_add_media')}
                            </button>
                        )}
                    </div>
                </SortableContext>
            </DndContext>

            <input
                ref={input}
                type="file"
                multiple={max > 1}
                accept={ACCEPT[kind]}
                className="hidden"
                onChange={(event) => {
                    upload(Array.from(event.target.files ?? []));
                    event.target.value = '';
                }}
            />

            <p className="text-xs text-muted-foreground">{t(HINT[kind], { max })}</p>
        </div>
    );
}

function MediaTile({ item, index, onRemove }: { item: PublicationMedia; index: number; onRemove: () => void }) {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id: item.path });

    return (
        <div
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className={cn('group relative aspect-square cursor-grab overflow-hidden rounded-md border bg-muted', isDragging && 'z-10 opacity-70')}
            {...attributes}
            {...listeners}
        >
            {item.type === 'image' && <img src={item.url} alt="" className="size-full object-cover" />}
            {item.type === 'video' && <video src={item.url} muted className="size-full object-cover" />}
            {item.type === 'document' && (
                <span className="flex size-full flex-col items-center justify-center gap-1 p-1 text-center">
                    <FileText className="size-6 text-muted-foreground" />
                    <span className="line-clamp-2 text-[10px] text-muted-foreground">{item.title || 'PDF'}</span>
                </span>
            )}
            <span className="absolute top-1 left-1 rounded bg-black/60 px-1.5 text-[10px] text-white tabular-nums">{index + 1}</span>
            <button
                type="button"
                aria-label={t('marketing:composer_remove_media')}
                onPointerDown={(event) => event.stopPropagation()}
                onClick={onRemove}
                className="absolute top-1 right-1 rounded-full bg-black/60 p-0.5 text-white opacity-0 transition-opacity group-hover:opacity-100 focus-visible:opacity-100"
            >
                <X className="size-3.5" />
            </button>
        </div>
    );
}
