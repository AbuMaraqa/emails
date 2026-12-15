import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

/**
 * Keeps the panel colour in the page head in step with the server: a saved colour shows at once,
 * without a reload. The first paint comes from the root Blade view.
 */
export function useDashboardTheme(): void {
    const page = usePage();
    const css = computed(() => (page.props.dashboardTheme as { css: string } | undefined)?.css);

    watch(css, (value) => {
        if (!value || typeof document === 'undefined') return;

        const style = document.getElementById('app-theme');

        if (style && style.textContent !== value) style.textContent = value;
    });
}
