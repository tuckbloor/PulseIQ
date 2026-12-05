export const stages = {
    reported: 'Reported',
    action_plan: 'Action plan',
    verification: 'Effectiveness check',
    closed: 'Closed',
} as const;

export type Stage = keyof typeof stages;

export function formatDate(date: string) {
    const value = date.length === 10 ? date + 'T00:00:00' : date;
    return new Date(value).toLocaleDateString(undefined, {
        dateStyle: 'medium',
    });
}
