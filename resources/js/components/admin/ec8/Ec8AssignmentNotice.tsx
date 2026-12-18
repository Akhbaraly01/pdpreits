import { MapPin } from 'lucide-react';

export type Ec8Assignment = {
    level: 'polling_unit' | 'ward' | 'lga' | 'state' | null;
    locked: boolean;
    state_name: string | null;
    lga_name: string | null;
    ward_name: string | null;
    polling_unit_name: string | null;
    polling_unit_code: string | null;
    state_id: number | null;
    lga_id: number | null;
    ward_id: number | null;
    polling_unit_id: number | null;
};

const LEVEL_LABEL: Record<string, string> = {
    polling_unit: 'Polling unit agent',
    ward: 'Ward agent',
    lga: 'LGA agent',
    state: 'State agent',
};

export function Ec8AssignmentNotice({ assignment }: { assignment: Ec8Assignment }) {
    if (!assignment.locked) return null;

    const parts = [
        assignment.state_name,
        assignment.lga_name,
        assignment.ward_name,
        assignment.polling_unit_name
            ? `${assignment.polling_unit_name}${assignment.polling_unit_code ? ` (${assignment.polling_unit_code})` : ''}`
            : null,
    ].filter(Boolean);

    return (
        <div className="mb-4 flex items-start gap-2 rounded-2xl border border-primary/30 bg-primary/10 px-4 py-3 text-sm text-foreground" role="status">
            <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
            <p>
                <span className="font-semibold">{assignment.level ? LEVEL_LABEL[assignment.level] : 'Assigned agent'}:</span>{' '}
                {parts.join(' → ')}. Your assignment is pre-filled and locked — you only need to record the results and upload the signed form.
            </p>
        </div>
    );
}

export default Ec8AssignmentNotice;
