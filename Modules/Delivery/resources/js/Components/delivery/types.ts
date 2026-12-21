// Prototype-shaped view model for the Delivery screens (v11 office/model.ts).
// Ids are stringified database ids so the prototype markup ports verbatim.

export type Lane = 'Backlog' | 'To do' | 'In progress' | 'Review' | 'Done';
export type Stage = 'Discover' | 'Develop' | 'Deploy' | 'Complete';
export type Priority = 'Low' | 'Medium' | 'High';

export type Member = { id: string; name: string; role: string };

export type Comment = { id: string; author: string; body: string; at: string };

export type Version = {
    id: string;
    title: string;
    url: string;
    description: string;
    created: string;
    shared: boolean;
    status: 'Pending' | 'Approved' | 'Changes requested';
    comments: Comment[];
};

export type Project = {
    team?: string[];
    id: string;
    code: string;
    leadId: string;
    accountId: string;
    name: string;
    client: string;
    owner: string;
    start: string;
    due: string;
    description: string;
    stage: Stage;
    sprint: string;
    sprintGoal: string;
    clientAccess: boolean;
    versions: Version[];
    /** board column id per lane, so moves post a real column */
    lanes: Record<Lane, number>;
};

export type Task = {
    id: string;
    projectId: string;
    title: string;
    description: string;
    assignee: string;
    due: string;
    sprint: string;
    status: Lane;
    points: number;
    priority: Priority;
    blocked: string;
    /** ids of predecessor tasks (task_dependencies) */
    after: string[];
};

export type ProjectMessage = {
    id: string;
    projectId: string;
    body: string;
    at: string;
    from: 'client' | 'team';
    author: string;
};

export type DeliveryProps = {
    organization: { id: number; name: string; slug: string; currency: string };
    projects: Project[];
    tasks: Task[];
    members: Member[];
    accounts: { id: string; name: string }[];
    messages: ProjectMessage[];
    me: string;
    today: string;
    canManage: boolean;
    /** filled by ProjectControlData for ?view=control only */
    control?: unknown;
};
