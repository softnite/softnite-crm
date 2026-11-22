/** Data every page receives from the server (App\Http\Middleware\HandleInertiaRequests). */

export type Role = 'master' | 'admin' | 'sub_admin' | 'agent' | 'partner';

export interface AuthUser {
    id: number;
    name: string;
    email: string | null;
    agent_code: string | null;
    role: Role;
    agent_kind: 'human' | 'ai' | null;
    status: 'available' | 'break' | 'offline' | null;
    locale: string;
}

export interface Language {
    code: string;
    name: string;
    english: string;
}

export interface SharedProps {
    auth: { user: AuthUser | null; loginAs: boolean; menus: string[] | null };
    company: string;
    locale: string;
    translations: Record<string, string>;
    languages: Language[];
    flash: { success: string | null; error: string | null };
    errors: Record<string, string>;
    [key: string]: unknown;
}

/** Laravel pagination as sent by ->paginate()->through(). */
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

/** A lead as agents see it — phone and email are always masked. */
export interface AgentLead {
    id: number;
    name: string;
    phone: string;
    email: string | null;
    state: string | null;
    city: string | null;
    language: string | null;
    source: string;
    status: string;
    attempts: number;
    reschedule_at: string | null;
    campaign: string | null;
    extra: Record<string, string> | null;
}

export interface CallRow {
    transfers: number;
    id: number;
    direction: 'in' | 'out';
    customer: string;
    phone: string;
    lead_id: number | null;
    agent: string | null;
    dni: string | null;
    dtmf: string | null;
    status: string;
    is_missed: boolean;
    started_at: string | null;
    talk_seconds: number;
    total_seconds: number;
    has_recording: boolean;
    quality: number | null;
    charged?: number;
    ai_total?: number | null;
    ai_summary?: string | null;
    marks?: Record<string, number> | null;
    remarks?: string | null;
}

/** A ticket (service request) in a list. */
export interface TicketRow {
    id: number;
    subject: string;
    category: string;
    priority: string;
    status: string;
    updated_at: string;
    replies_count: number;
    partner: { name: string } | null;
    campaign: { name: string } | null;
    author: { name: string } | null;
}

/** A ticket with its whole conversation. */
export interface TicketDetail {
    id: number;
    subject: string;
    category: string;
    priority: string;
    status: string;
    partner: { name: string } | null;
    campaign: { name: string } | null;
    replies: {
        id: number;
        body: string;
        created_at: string;
        user: { id: number; name: string; role: string } | null;
    }[];
}
