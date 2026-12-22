export type Muscle = {
    slug: string;
    name: string;
    details?: string[];
    role: 'primary' | 'secondary' | 'stabilizer';
};

export type AnatomyNode = {
    id: number;
    name: string;
    parent_id: number | null;
    muscle_group_id: number;
    map_zone: string | null;
};
export type AnatomyGroup = {
    id: number;
    name: string;
    slug: string;
    source: string | null;
    keywords: string | null;
};
