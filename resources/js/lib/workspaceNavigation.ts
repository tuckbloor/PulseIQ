import {
    BarChart3,
    Bot,
    Bell,
    CalendarCheck,
    ClipboardList,
    FileText,
    FileUp,
    GraduationCap,
    LayoutGrid,
    MessageSquare,
    ShieldAlert,
    Truck,
    Search,
    Settings2,
    Users,
    Wrench,
} from '@lucide/vue';
import { dashboard } from '@/routes';
import { index as assets } from '@/routes/assets';
import { index as audits } from '@/routes/audits';
import { index as customers } from '@/routes/customers';
import { index as migration } from '@/routes/document-migration';
import { ask, inbox, index as documents, search } from '@/routes/documents';
import { index as nonconformances } from '@/routes/nonconformances';
import { index as users } from '@/routes/quality-access';
import { edit as ai } from '@/routes/quality-ai';
import { edit as workflows } from '@/routes/quality-workflow';
import { index as reports } from '@/routes/reports';
import { index as risks } from '@/routes/risks';
import { index as suppliers } from '@/routes/suppliers';
import { index as training } from '@/routes/training';
import type { NavItem, User } from '@/types';

export function workspaceNavigation(role: User['quality_role']) {
    const overview: NavItem[] = [
        { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    ];
    if (!role) {
        return [{ label: 'Workspace', items: overview }];
    }

    overview.push({ title: 'Document inbox', href: inbox(), icon: Bell });

    const operations: NavItem[] = [
        { title: 'People and training', href: training(), icon: GraduationCap },
        { title: 'Assets', href: assets(), icon: Wrench },
        { title: 'Suppliers', href: suppliers(), icon: Truck },
    ];

    const groups: { label: string; items: NavItem[] }[] = [
        { label: 'Workspace', items: overview },
        {
            label: 'Quality',
            items: [
                {
                    title: 'Document control',
                    href: documents(),
                    icon: FileText,
                },
                {
                    title: 'NCR and CAPA',
                    href: nonconformances(),
                    icon: ClipboardList,
                },
                { title: 'Document search', href: search(), icon: Search },
                { title: 'Ask PulseIQ', href: ask(), icon: Bot },
                { title: 'Audits', href: audits(), icon: CalendarCheck },
                { title: 'Risk register', href: risks(), icon: ShieldAlert },
            ],
        },
        { label: 'Operations', items: operations },
    ];

    if (role === 'manager') {
        operations.push({
            title: 'Customers',
            href: customers(),
            icon: MessageSquare,
        });
        groups.push({
            label: 'Administration',
            items: [
                { title: 'Reports', href: reports(), icon: BarChart3 },
                { title: 'Users and roles', href: users(), icon: Users },
                { title: 'AI settings', href: ai(), icon: Bot },
                { title: 'Migration preview', href: migration(), icon: FileUp },
                {
                    title: 'Workflow settings',
                    href: workflows(),
                    icon: Settings2,
                },
            ],
        });
    }

    return groups;
}
