import { cn } from "@/lib/utils";

interface DangerCardProps {
    children: React.ReactNode;
    className?: string;
}

export const DangerCard = ({
    children,
    className = '',
}: DangerCardProps) => {
    return (
        <div className={cn("flex justify-between border border-danger rounded-lg p-4 bg-card", className)}>
            {children}
        </div>
    );
};