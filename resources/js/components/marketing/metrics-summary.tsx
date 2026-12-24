import { Eye, Heart, MousePointerClick, Radio, Users } from 'lucide-react';

import { StatCard, StatStrip } from '@/components/admin/dashboard/stat-card';

import type { MetricsSummary as Summary, SummaryFigure } from './types';

const FIGURES = [
    { key: 'followers', icon: Users },
    { key: 'reach', icon: Radio },
    { key: 'views', icon: Eye },
    { key: 'interactions', icon: Heart },
    { key: 'profile_visits', icon: MousePointerClick },
] as const;

// change against the 30 days before; nothing to compare without a previous value
const trend = ({ value, previous }: SummaryFigure): string | undefined => {
    if (value === null || !previous) return undefined;
    const change = Math.round(((value - previous) / previous) * 100);
    return t('marketing:summary_vs_previous', {
        change: `${change > 0 ? '+' : ''}${change}%`,
    });
};

export function MetricsSummary({ summary }: { summary: Summary }) {
    return (
        <section className="space-y-2">
            <h2 className="text-sm font-medium text-muted-foreground">{t('marketing:summary_title')}</h2>
            <StatStrip className="grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">
                {FIGURES.map(({ key, icon }) => (
                    <StatCard
                        key={key}
                        icon={icon}
                        label={t(`marketing:summary_${key}`)}
                        value={summary[key].value === null ? '—' : summary[key].value.toLocaleString()}
                        hint={key === 'followers' ? t('marketing:summary_followers_hint') : trend(summary[key])}
                    />
                ))}
            </StatStrip>
        </section>
    );
}
