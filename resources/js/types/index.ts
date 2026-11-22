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
    photo: string | null;
}

export interface Language {
    code: string;
    name: string;
    english: string;
}

export interface SharedProps {
    auth: { user: AuthUser | null; loginAs: boolean; menus: string[] | null };
    unread: { alerts: number; chat: number } | null; // partner's menu badges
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
    phone_2: string | null;
    address: string | null;
    product: string | null;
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
    points: string[];
    marks?: Record<string, number> | null;
    remarks?: string | null;
}

/** A partner's service request (App\Models\Ticket). */
export type ServiceRequestType = {
    group: string;
    name: string;
    needs: 'services' | 'agent' | 'number' | null;
    answers: Record<string, string>;
};
export type ServiceRequest = {
    id: number;
    no: string;
    type: string;
    subject: string;
    status: string;
    partner: string | null;
    created_at: string;
    details: {
        services?: { id: number; name: string; grade: string; price: number }[];
        agent?: { id: number; name: string; code: string };
        number?: string;
    };
    history: { at: string | null; by: string | null; text: string; status: string | null }[];
};
