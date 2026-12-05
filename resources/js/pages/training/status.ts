export type TrainingStatus = 'assigned' | 'submitted' | 'verified';

export type TrainingSummary = {
    id: number;
    title: string;
    type: 'training' | 'qualification';
    learner_name: string;
    due_on: string;
    status: TrainingStatus;
    expires_on: string | null;
    superseded: boolean;
};

export function trainingStatus(record: TrainingSummary, today: string) {
    if (record.superseded) return 'Revision superseded';
    if (record.status === 'verified')
        return record.expires_on && record.expires_on < today
            ? 'Expired'
            : 'Verified';
    if (record.status === 'submitted') return 'Awaiting review';
    return record.due_on < today ? 'Overdue' : 'Assigned';
}
