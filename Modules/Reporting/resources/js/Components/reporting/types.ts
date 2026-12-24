type Movement = {
    date: string;
    kind: string;
    project: string;
    amount: number;
};

export type ProjectResult = {
    id: string;
    name: string;
    client: string;
    stage: string;
    due: string | null;
    all: number;
    done: number;
    tickets: number;
    paid: number | null;
};

export type Overview = {
    won: number;
    leads: number;
    accepted: number;
    received: number | null;
    movements: Movement[];
    stages: Record<string, number>;
    tasks: Record<string, number>;
    projects: ProjectResult[];
};
