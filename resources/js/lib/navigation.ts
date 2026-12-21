import {
    Home,
    Settings,
    Dumbbell,
    Library,
    CalendarDays,
    History,
    ChartNoAxesCombined,
    Users,
    Utensils,
    Moon,
} from '@lucide/vue';
import {
    dashboard,
    routines,
    exercises,
    calendar,
    history,
    progress,
} from '@/routes';
import { index as nutrition } from '@/routes/nutrition';
import { index as recovery } from '@/routes/recovery';
import { index as coaching } from '@/routes/coaching';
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
    { title: 'Nutrición', href: nutrition(), icon: Utensils, quick: false },
    { title: 'Recuperación', href: recovery(), icon: Moon, quick: false },
    { title: 'Coaching', href: coaching(), icon: Users, quick: false },
    { title: 'Configuración', href: edit(), icon: Settings, quick: false },
];
