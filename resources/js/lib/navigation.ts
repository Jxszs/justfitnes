import {
    Home,
    Settings,
    Dumbbell,
    Library,
    CalendarDays,
    History,
    ChartNoAxesCombined,
} from '@lucide/vue';
import {
    dashboard,
    routines,
    exercises,
    calendar,
    history,
    progress,
} from '@/routes';
import { edit } from '@/routes/profile';
export const menu = [
    { title: 'Inicio', href: dashboard(), icon: Home, quick: true },
    { title: 'Rutinas', href: routines(), icon: Dumbbell, quick: true },
    { title: 'Ejercicios', href: exercises(), icon: Library, quick: false },
    { title: 'Calendario', href: calendar(), icon: CalendarDays, quick: true },
    { title: 'Historial', href: history(), icon: History, quick: true },
    {
        title: 'Progreso',
        href: progress(),
        icon: ChartNoAxesCombined,
        quick: false,
    },
    { title: 'Configuración', href: edit(), icon: Settings, quick: false },
];
