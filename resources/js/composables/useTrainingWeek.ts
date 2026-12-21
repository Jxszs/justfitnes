import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';

export function useTrainingWeek(
    ranges?: () => { week_start_date: string; week_end_date: string }[],
) {
    const page = usePage();
    const now = ref(new Date());
    let timer: ReturnType<typeof setInterval>;
    onMounted(() => {
        timer = setInterval(() => {
            now.value = new Date();
        }, 60000);
    });
    onUnmounted(() => clearInterval(timer));
    return computed(() => {
        const settings = page.props.calendarSettings;
        const zone =
            settings?.timezone ||
            Intl.DateTimeFormat().resolvedOptions().timeZone;
        // Convert the configured civil date to a UTC calendar axis before adding days across DST.
        const parts = new Intl.DateTimeFormat('en-US', {
            timeZone: zone,
            year: 'numeric',
            month: 'numeric',
            day: 'numeric',
        }).formatToParts(now.value);
        const part = (type: string) =>
            Number(parts.find((p) => p.type === type)?.value);
        const today = new Date(
            Date.UTC(part('year'), part('month') - 1, part('day')),
        );
        const iso = today.toISOString().slice(0, 10);
        const plan = ranges?.().find(
            (r) => r.week_start_date <= iso && iso <= r.week_end_date,
        );
        const offset = plan
            ? (today.getTime() -
                  Date.parse(plan.week_start_date + 'T00:00:00Z')) /
              86400000
            : (today.getUTCDay() + 7 - (settings?.firstDay ?? 1)) % 7;
        const fmt = new Intl.DateTimeFormat('es-CL', {
            dateStyle: 'full',
            timeZone: 'UTC',
        });
        const days = Array.from({ length: 7 }, (_, i) => {
            const day = new Date(today);
            day.setUTCDate(today.getUTCDate() + i - offset);
            return {
                iso: day.toISOString().slice(0, 10),
                label: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'][
                    day.getUTCDay()
                ],
                num: day.getUTCDate(),
                active: i === offset,
                full: fmt.format(day),
            };
        });
        return { days, date: fmt.format(today) };
    });
}
