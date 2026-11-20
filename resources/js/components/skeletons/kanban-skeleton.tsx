import { Skeleton } from '@/components/ui/skeleton';

export function KanbanSkeleton() {
    return (
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4 h-[85vh]">

            <Skeleton className='flex-1 h-full flex flex-col p-4 gap-4' >
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
            </Skeleton>
            <Skeleton className='flex-1 h-full flex flex-col p-4 gap-4' >
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
            </Skeleton>
            <Skeleton className='flex-1 h-full flex flex-col p-4 gap-4' >
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
            </Skeleton>
            <Skeleton className='flex-1 h-full flex flex-col p-4 gap-4' >
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
                {/* <Skeleton className='h-50 bg-muted-foreground/15' /> */}
            </Skeleton>

        </div>
    );
}
