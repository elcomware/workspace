import type { News, NewsRef } from '@/components/design-system/ProjectNews';
import type { Invoice } from '../billingDocument';
import type { Summary } from '../ClientShell';
import type { Updates } from '../ProjectUpdates';
export type Activity = {
    id: string;
    at: string;
    author: string;
    body: string;
    fromClient: boolean;
};
export type SharedFile = {
    id: string;
    title: string;
    url: string;
    description: string;
    created: string;
    status: string;
    comments: Activity[];
};
export type Ticket = {
    reference?: string | null;
    id: string;
    title: string;
    body: string;
    at: string;
    status: string;
    owner: string;
    replies: Activity[];
    olderBefore?: string | null;
};
export type Props = {
    updates: Updates & { news?: (News & { ref: NewsRef })[] };
    organization: { name: string; slug: string };
    project: Summary;
    branding?: { logo: string | null; cover: string | null };
    projects: { id: string; name: string }[];
    access: { canApprove: boolean; expires: string | null };
    messages: Activity[];
    tickets: Ticket[];
    files: SharedFile[];
    invoices: Invoice[];
};
