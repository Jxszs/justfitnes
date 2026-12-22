import dictionary from '../../../database/data/anatomy-v1.json';
import { contours } from './muscleContours';
import type { Projection } from './muscleContours';
import type { Muscle } from '@/types/muscle';

export const sections = dictionary;
export const muscles = sections.flatMap((section) =>
    section.muscles.map((m) => ({ ...m, group: section.name })),
);
export const byName = new Map(muscles.map((m) => [m.name, m]));
export type Mark = Projection & {
    label: string;
    name: string;
    part: string;
    group: string;
    role: Muscle['role'] | 'focus' | 'related';
};
export function marksFor(name: string, role: Mark['role'], part = ''): Mark[] {
    const muscle = byName.get(name);
    if (!muscle) return [];
    return contours[name].flatMap((shape, i) => {
        const region = muscle.parts[i] ?? '';
        if (part && part !== region) return [];
        return [
            {
                ...shape,
                role,
                name,
                part: region,
                group: muscle.group,
                label: region ? name + ' · ' + region : name,
            },
        ];
    });
}
export function selectedMarks(groups: Muscle[]) {
    const marks = new Map<string, Mark>();
    // Groups without a dedicated silhouette use a composite regional projection.
    const regional: Record<string, string[]> = {
        'Manguito rotador': [
            'Supraespinoso',
            'Infraespinoso',
            'Redondo menor',
            'Subescapular',
        ],
        'Tórax y respiración': ['Serrato anterior', 'Diafragma'],
        'Suelo pélvico': ['Elevador del ano', 'Coccígeo'],
        'Abductores de cadera': ['Tensor de la fascia lata'],
        'Rotadores de cadera': [
            'Piriforme',
            'Cuadrado femoral',
            'Obturador externo',
        ],
        'Flexores de cadera': ['Psoas mayor', 'Ilíaco', 'Sartorio'],
    };
    for (const role of ['stabilizer', 'secondary', 'primary'] as const) {
        for (const g of groups.filter((group) => group.role === role)) {
            for (const label of g.details?.length
                ? g.details
                : (regional[g.name] ?? [])) {
                const [name, part] = label.split(' · ');
                for (const mark of marksFor(name, role, part))
                    marks.set(mark.label, mark);
            }
        }
    }
    return [...marks.values()].sort((x, y) => Number(x.deep) - Number(y.deep));
}

// These are the original anterior/posterior path groups of the two licensed figures.
// Hair remains neutral. Finer projections are layered over these groups.
const faces = [
    [
        [
            'Pecho',
            'Abdomen',
            'Abdomen',
            'Bíceps',
            'Tríceps',
            'Cuello',
            'Espalda',
            'Hombros',
            'Aductores',
            'Cuádriceps',
            'Rodilla, pierna y tobillo',
            'Rodilla, pierna y tobillo',
            'Gemelos',
            'Antebrazos',
            'Manos',
            'Rodilla, pierna y tobillo',
            'Pies',
            'Mandíbula',
            '',
        ],
        [
            'Cuello',
            'Espalda',
            'Hombros',
            'Espalda',
            'Tríceps',
            'Espalda',
            'Antebrazos',
            'Glúteos',
            'Aductores',
            'Isquiotibiales',
            'Gemelos',
            'Rodilla, pierna y tobillo',
            'Pies',
            'Manos',
            'Cuello',
            '',
        ],
    ],
    [
        [
            'Cuello',
            'Espalda',
            '',
            'Hombros',
            'Mandíbula',
            'Pecho',
            'Bíceps',
            'Tríceps',
            'Abdomen',
            'Abdomen',
            'Antebrazos',
            'Manos',
            'Aductores',
            'Cuádriceps',
            'Rodilla, pierna y tobillo',
            'Rodilla, pierna y tobillo',
            'Gemelos',
            'Rodilla, pierna y tobillo',
            'Pies',
        ],
        [
            '',
            'Cuello',
            'Espalda',
            'Hombros',
            'Espalda',
            'Espalda',
            'Tríceps',
            'Antebrazos',
            'Manos',
            'Glúteos',
            'Aductores',
            'Isquiotibiales',
            'Gemelos',
            'Pies',
        ],
    ],
];
export function sectionAt(female: boolean, side: number, index: number) {
    return faces[Number(female)][side][index];
}
export const frames = [
    ['0 0 724 1448', '724 0 724 1448'],
    ['-50 -40 734 1538', '776 -32 734 1538'],
];
function alignment(
    group: string,
    back: boolean,
): [number, number, number, number] {
    switch (group) {
        case 'Manos':
            return [1.08, 0.94, 0, 3];
        case 'Antebrazos':
            return [1.22, 1, -48, -24];
        case 'Bíceps':
        case 'Tríceps':
            return [1, 1, -17, -25];
        case 'Hombros':
        case 'Manguito rotador':
            return [0.91, 0.93, 0, 4];
        case 'Pecho':
            return [0.97, 0.97, 0, 12];
        case 'Cuello':
        case 'Mandíbula':
            return [1, 1, 0, -7];
        case 'Espalda':
            return [1, 0.98, 0, -10];
        case 'Pies':
            return [1, 1, 0, 96];
        case 'Gemelos':
        case 'Rodilla, pierna y tobillo':
            return [1, 1.24, 0, -204];
        case 'Isquiotibiales':
        case 'Cuádriceps':
        case 'Aductores':
            return [1.08, 1.18, 0, -144];
        case 'Glúteos':
        case 'Rotadores de cadera':
            return [1.09, 1.1, 0, -65];
        default:
            return [1, 1, 0, back ? 0 : -18];
    }
}
export function placement(mark: Mark, female: boolean, sign: number) {
    const center = female ? (mark.side ? 1143 : 321) : mark.side ? 1084 : 364;
    const [sx, sy, dx, dy] = female
        ? alignment(mark.group, !!mark.side)
        : [1, 1, 0, 0];
    return `matrix(${sign * sx} 0 0 ${sy} ${center + sign * dx} ${dy})`;
}
