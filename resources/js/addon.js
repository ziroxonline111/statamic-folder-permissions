import Overview from './pages/Overview.vue';

Statamic.booting(() => {
    Statamic.$inertia.register('statamic-folder-permissions::Overview', Overview);
});
