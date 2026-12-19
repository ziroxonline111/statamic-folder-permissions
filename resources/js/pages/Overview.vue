<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head } from '@statamic/cms/inertia';
import { Alert, Badge, Button, Description, Field, Header, Heading, Icon, Input, Panel, Select } from '@statamic/cms/ui';
import { http } from '../http.js';

const props = defineProps({
    subjects: { type: Array, default: () => [] },
    checkUrl: String,
    settingsUrl: { type: String, default: null },
    ruleCount: { type: Number, default: 0 },
    problem: { type: String, default: null },
    rulesFile: { type: String, default: null },
    pro: { type: Boolean, default: true },
    canCheckPeople: { type: Boolean, default: false },
});

const problemText = computed(() => [
    __('Until they can be read, every asset folder is closed to everyone except super admins and people who may configure asset containers.'),
    props.rulesFile
        ? __('Fix :file by hand, for example a merge conflict left in it, then reload this page.', { file: props.rulesFile })
        : __('Fix the rules where your site keeps its addon settings, then reload this page.'),
    __('The error was: :problem', { problem: props.problem }),
].join(' '));

// Statamic's panel headings are HTML. A role, group or email address in one is shown as written.
function escapeHtml(text) {
    return String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

// Each folder name is its own part of the address.
function browseUrl(container, folder) {
    return container.browseUrl + (folder.path ? '/' + folder.path.split('/').map(encodeURIComponent).join('/') : '');
}

const subject = ref(props.subjects.find((s) => s.ruled)?.value ?? props.subjects[0]?.value ?? null);
const email = ref('');
const result = ref(null);
const loading = ref(false);
const error = ref(null);
const checkedLabel = ref('');

const levels = {
    full: { label: __('Full access'), color: 'green', text: __('Can see, upload, edit, move and delete files, as far as their Statamic permissions allow.') },
    view: { label: __('View only'), color: 'sky', text: __('Can see and use the files, but not change them.') },
    path: { label: __('Passes through'), color: 'amber', text: __('Shown only as the way to a folder further down. Its own files stay hidden.') },
    hidden: { label: __('Hidden'), color: 'default', text: __('Not shown in the asset browser, search, the file picker or the move dialog.') },
};

const restricted = computed(() => (result.value?.containers ?? []).filter((c) => c.restricted));
const open = computed(() => (result.value?.containers ?? []).filter((c) => !c.restricted));

function counts(container) {
    return Object.fromEntries(Object.keys(levels).map((key) => [key, container.folders.filter((f) => f.access === key).length]));
}

async function check(byEmail = false) {
    loading.value = true;
    error.value = null;

    const payload = byEmail ? { email: email.value } : { subject: subject.value };

    try {
        const response = await http().post(props.checkUrl, payload);
        result.value = response.data;
        checkedLabel.value = byEmail ? email.value : props.subjects.find((s) => s.value === subject.value)?.label ?? '';
    } catch (e) {
        error.value = e.response?.data?.message ?? __('Something went wrong. Please try again.');
        result.value = null;
    } finally {
        loading.value = false;
    }
}

function pick(value) {
    subject.value = value;
    email.value = '';
    check();
}

onMounted(() => subject.value && check());
</script>

<template>
    <Head :title="__('Folder Permissions')" />

    <div class="max-w-page mx-auto" data-max-width-wrapper>
        <Header :title="__('Folder Permissions')" icon="folder-lock">
            <Button v-if="settingsUrl" :href="settingsUrl" icon="cog" :text="__('Edit rules')" variant="primary" />
        </Header>

        <Description
            class="-mt-4 mb-6"
            :text="canCheckPeople
                ? __('See every asset folder a role, a user group or a person can reach. Rules only take access away: Statamic\'s own permissions still apply inside their folders.')
                : __('See every asset folder a role or a user group can reach. Rules only take access away: Statamic\'s own permissions still apply inside their folders.')"
        />

        <!-- The problem quotes the rules file, so it is shown as text, never as HTML. -->
        <Alert v-if="problem" variant="error" class="mb-6">
            <Heading :text="__('Folder Permissions cannot read its rules')" />
            <Description>{{ problemText }}</Description>
        </Alert>

        <Alert
            v-else-if="!pro"
            variant="warning"
            class="mb-6"
            :heading="__('Roles need Statamic Pro')"
            :text="__('Roles and user groups are part of Statamic Pro. On Statamic Core only the super admin signs in, and super admins always see every folder.')"
        />

        <Alert
            v-else-if="!ruleCount"
            variant="tip"
            class="mb-6"
            :heading="__('No rules yet')"
            :text="__('Everyone keeps Statamic\'s own permissions. Add a rule to give a role or user group its own folders.')"
        />

        <Panel class="mb-6">
            <div class="grid items-end gap-4 p-4" :class="{ 'sm:grid-cols-[minmax(0,20rem)_auto_minmax(0,1fr)]': canCheckPeople, 'sm:grid-cols-[minmax(0,20rem)]': !canCheckPeople }">
                <Field :label="__('Role or user group')" id="karelia-fp-subject">
                    <Select
                        id="karelia-fp-subject"
                        :aria-label="__('Role or user group')"
                        :model-value="subject"
                        :options="subjects"
                        option-label="label"
                        option-value="value"
                        :placeholder="__('Choose…')"
                        @update:model-value="pick"
                    />
                </Field>
                <div v-if="canCheckPeople" class="text-sm text-gray-600 dark:text-gray-400 sm:pb-2.5">{{ __('or') }}</div>
                <form v-if="canCheckPeople" class="flex items-end gap-2" @submit.prevent="check(true)">
                    <Field class="flex-1 min-w-0" :label="__('A person')" id="karelia-fp-email">
                        <Input id="karelia-fp-email" v-model="email" type="email" :placeholder="__('Email address')" />
                    </Field>
                    <Button type="submit" :text="__('Check')" :disabled="!email" :loading="loading" />
                </form>
            </div>
        </Panel>

        <Alert v-if="error" variant="error" class="mb-6">
            <Description>{{ error }}</Description>
        </Alert>

        <template v-if="result">
            <Alert
                v-if="result.exempt"
                variant="success"
                class="mb-6"
                :heading="__('Sees every folder')"
                :text="result.super
                    ? __('Super admins are never restricted by folder rules.')
                    : __('People who may configure asset containers are never restricted by folder rules.')"
            />

            <template v-else>
                <Panel v-if="result.rules.length" class="mb-6" :heading="__('Rules that apply to :name', { name: escapeHtml(checkedLabel) })">
                    <div class="divide-y divide-gray-100 dark:divide-gray-800">
                        <div v-for="(rule, i) in result.rules" :key="i" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2.5 text-sm">
                            <span class="font-medium">{{ rule.container }}</span>
                            <code class="text-xs">{{ rule.folder || __('whole container') }}</code>
                            <Badge :color="levels[rule.access].color" :text="levels[rule.access].label" size="sm" />
                            <span class="text-gray-500 dark:text-gray-400 ms-auto">{{ __('through') }} {{ rule.through.join(', ') }}</span>
                        </div>
                    </div>
                </Panel>

                <Panel v-for="container in restricted" :key="container.handle" class="mb-6">
                    <div class="flex flex-wrap items-center gap-3 px-4 pt-4 pb-3">
                        <Heading :text="container.title" size="lg" icon="assets" />
                        <div class="flex flex-wrap gap-1.5 ms-auto">
                            <template v-for="(level, key) in levels" :key="key">
                                <Badge v-if="counts(container)[key]" :color="level.color" size="sm" :text="`${counts(container)[key]} ${level.label.toLowerCase()}`" />
                            </template>
                        </div>
                    </div>
                    <div v-if="container.truncated" class="px-4 pb-3 text-sm text-gray-600 dark:text-gray-400">
                        {{ __('This container has more than :count folders. The first :count are shown, and the counts above cover only those.', { count: '1,000' }) }}
                    </div>
                    <div class="divide-y divide-gray-100 dark:divide-gray-800 border-t border-gray-100 dark:border-gray-800">
                        <div
                            v-for="folder in container.folders"
                            :key="folder.path"
                            class="flex items-center gap-3 px-4 py-2 text-sm"
                        >
                            <div class="flex items-center gap-2 min-w-0" :style="{ paddingInlineStart: `${folder.depth * 1.25}rem` }">
                                <Icon :name="folder.path === '' ? 'assets' : (folder.access === 'hidden' ? 'folder-lock' : 'folder')" class="size-4 shrink-0 text-gray-500" />
                                <a
                                    :href="browseUrl(container, folder)"
                                    class="truncate hover:underline"
                                    :class="{ 'text-gray-600 dark:text-gray-400': folder.access === 'hidden' }"
                                >
                                    {{ folder.path === '' ? __('Top level of :container', { container: container.title }) : folder.name }}
                                </a>
                            </div>
                            <Badge class="ms-auto shrink-0" :color="levels[folder.access].color" :text="levels[folder.access].label" size="sm" />
                        </div>
                    </div>
                </Panel>

                <Panel v-if="open.length" class="mb-6" :heading="__('Containers without rules for :name', { name: escapeHtml(checkedLabel) })">
                    <div class="px-4 pb-4 text-sm text-gray-600 dark:text-gray-400">
                        <p class="mb-2">{{ open.map((c) => c.title).join(', ') }}</p>
                        <p>{{ __('Here Statamic\'s own permissions apply, folder by folder, as if the addon was not installed.') }}</p>
                    </div>
                </Panel>

                <div class="grid sm:grid-cols-2 gap-3 mb-8">
                    <div v-for="(level, key) in levels" :key="key" class="flex items-start gap-3 text-sm">
                        <Badge :color="level.color" :text="level.label" size="sm" class="shrink-0 mt-0.5" />
                        <span class="text-gray-600 dark:text-gray-400">{{ level.text }}</span>
                    </div>
                </div>
            </template>
        </template>
    </div>
</template>
