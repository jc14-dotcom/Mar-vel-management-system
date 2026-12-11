<script setup lang="ts">
import Icon from '@/Components/Icon.vue';
import ComboBox from '@/Components/ComboBox.vue';
import type { ComboBoxOption } from '@/Components/ComboBox.vue';
import InputError from '@/Components/InputError.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useRealtimeUpdates } from '@/useRealtimeUpdates';
import type { PageProps } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

interface ProjectOption {
    id: number;
    name: string;
}

interface VoucherItem {
    description: string;
    amount: string;
    line_type: 'expense' | 'deduction' | 'heading';
}

interface VoucherItemRecord {
    description: string;
    amount: string | null;
    line_type: 'expense' | 'deduction' | 'heading';
}

interface VoucherRemark {
    id?: number;
    text: string;
    color: 'black' | 'red';
}

interface VoucherRecord {
    id: number;
    voucher_number: string;
    voucher_date: string;
    payee: string;
    project_id: number;
    project_name_snapshot: string;
    scope_of_work: string | null;
    created_by: string;
    prepared_by: string;
    recommended_by: string | null;
    noted_by: string | null;
    checked_by: string | null;
    approved_by: string | null;
    received_by: string | null;
    total_amount: string;
    status: 'draft' | 'printed' | 'reprint_required' | 'cancelled';
    record_version: number;
    items: VoucherItemRecord[];
    remarks: VoucherRemark[];
}

interface VoucherFormData {
    record_version: number | null;
    reason: string;
    voucher_date: string;
    payee: string;
    project_id: number | null;
    scope_of_work: string;
    prepared_by: string;
    recommended_by: string;
    noted_by: string;
    checked_by: string;
    approved_by: string;
    received_by: string;
    items: VoucherItem[];
    remarks: VoucherRemark[];
}

interface PrintSettings {
    company_name: string;
    form_number: string;
    effective_date: string;
    template_revision: string;
    procedural_notices: string;
}

const props = defineProps<{
    voucher: VoucherRecord | null;
    projects: ProjectOption[];
    employees: string[];
    preparedBy: string;
    today: string;
    printSettings: PrintSettings;
    currentPdfUrl: string | null;
}>();

const page = usePage<PageProps>();
const selectedProjectName = (voucher: VoucherRecord | null) =>
    voucher === null
        ? ''
        : props.projects.find((project) => project.id === voucher.project_id)?.name
            ?? voucher.project_name_snapshot;
const projectInput = ref(selectedProjectName(props.voucher));
const projectForm = useForm({ name: '' });
const voucherDateInput = ref<HTMLInputElement | null>(null);
const staleConflict = ref(false);
const projectOptions = computed<ComboBoxOption[]>(() =>
    props.projects.map((project) => ({ label: project.name, value: String(project.id) })));
const employeeOptions = computed<ComboBoxOption[]>(() =>
    props.employees.map((name, index) => ({ label: name, value: `${name}-${index}` })));

const form = useForm<VoucherFormData>({
    record_version: props.voucher?.record_version ?? null,
    reason: '',
    voucher_date: props.voucher?.voucher_date ?? props.today,
    payee: props.voucher?.payee ?? '',
    project_id: props.voucher?.project_id ?? null,
    scope_of_work: props.voucher?.scope_of_work ?? '',
    prepared_by: props.voucher?.prepared_by ?? props.preparedBy,
    recommended_by: props.voucher?.recommended_by ?? '',
    noted_by: props.voucher?.noted_by ?? '',
    checked_by: props.voucher?.checked_by ?? '',
    approved_by: props.voucher?.approved_by ?? '',
    received_by: props.voucher?.received_by ?? '',
    items: props.voucher?.items.map((item) => ({ ...item, amount: item.amount ?? '' })) ?? [
        { description: '', amount: '', line_type: 'expense' },
    ],
    remarks: props.voucher?.remarks.map((remark) => ({ ...remark })) ?? [],
});

const cancelForm = useForm({
    record_version: props.voucher?.record_version ?? 0,
    reason: '',
});

const isEditing = computed(() => props.voucher !== null);
const isCancelled = computed(() => props.voucher?.status === 'cancelled');
const needsEditReason = computed(() => ['printed', 'reprint_required'].includes(props.voucher?.status ?? ''));
const canCancel = computed(() => page.props.auth.can.cancelVouchers && isEditing.value && !isCancelled.value);
const canGeneratePdf = computed(() =>
    page.props.auth.can.printVouchers
    && isEditing.value
    && !isCancelled.value
    && ['draft', 'reprint_required', 'printed'].includes(props.voucher?.status ?? '')
    && !form.isDirty
    && !form.processing);
const csrfToken = typeof document === 'undefined'
    ? ''
    : document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const effectiveDateLabel = computed(() => {
    const [year, month, day] = props.printSettings.effective_date.split('-');

    return year && month && day ? `${month}/${day}/${year}` : '';
});
const voucherDateLabel = computed(() => {
    const [year, month, day] = form.voucher_date.split('-').map(Number);

    if (!year || !month || !day) {
        return '';
    }

    return new Intl.DateTimeFormat('en-US', {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month - 1, day)));
});
const statusLabel = (value: string) => value.replace(/_/g, ' ');
const matchingProject = computed(() => {
    const normalizedName = projectInput.value.trim().replace(/\s+/g, ' ').toLowerCase();

    return props.projects.find((project) =>
        project.name.trim().replace(/\s+/g, ' ').toLowerCase() === normalizedName);
});
const canAddProject = computed(() =>
    projectInput.value.trim() !== '' && !matchingProject.value && !projectForm.processing);
const projectAddOptionLabel = computed(() =>
    canAddProject.value && !isCancelled.value
        ? `Add “${projectInput.value.trim()}” to projects`
        : '');

const centsFor = (value: string): number => {
    const [whole = '', fractional = ''] = value.trim().split('.');

    if ((whole !== '' && !/^\d+$/.test(whole)) || (fractional !== '' && !/^\d{0,2}$/.test(fractional))) {
        return 0;
    }

    return Number(whole || 0) * 100 + Number((fractional + '00').slice(0, 2));
};

const totalPreview = computed(() => {
    const total = form.items.reduce((sum, item) => {
        if (item.line_type === 'heading') {
            return sum;
        }

        const amount = centsFor(item.amount);

        return sum + (item.line_type === 'deduction' ? -amount : amount);
    }, 0);

    return (total / 100).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
});

const itemError = (index: number, field: keyof VoucherItem) =>
    Object.entries(form.errors).find(([key]) => key === `items.${index}.${field}`)?.[1];

const remarkError = (index: number, field: keyof VoucherRemark) =>
    Object.entries(form.errors).find(([key]) => key === `remarks.${index}.${field}`)?.[1];

const addItem = () => {
    form.items.push({ description: '', amount: '', line_type: 'expense' });
};

const handleLineTypeChange = (item: VoucherItem) => {
    if (item.line_type === 'heading') {
        item.amount = '';
    }
};

const removeItem = (index: number) => {
    if (form.items.length > 1) {
        form.items.splice(index, 1);
    }
};

const addRemark = () => {
    form.remarks.push({ text: '', color: 'black' });
};

const removeRemark = (index: number) => {
    form.remarks.splice(index, 1);
};

watch(projectInput, () => {
    form.project_id = matchingProject.value?.id ?? null;
    form.clearErrors('project_id');
});

const addProject = (name: string) => {
    projectForm.name = name.trim();

    if (!projectForm.name) {
        return;
    }

    const destination = props.voucher
        ? route('vouchers.edit.projects.store', props.voucher.id)
        : route('vouchers.projects.store');

    projectForm.post(destination, {
        preserveScroll: true,
        onSuccess: () => {
            const createdProject = page.props.flash.createdProject;

            if (createdProject) {
                projectInput.value = createdProject.name;
                form.project_id = createdProject.id;
            }

            projectForm.reset();
        },
    });
};

const selectProject = (option: ComboBoxOption) => {
    form.project_id = Number(option.value);
    form.clearErrors('project_id');
};

const openVoucherDatePicker = () => {
    const input = voucherDateInput.value;

    if (!input || input.disabled) {
        return;
    }

    if (typeof input.showPicker === 'function') {
        input.showPicker();

        return;
    }

    input.focus();
    input.click();
};

const submit = () => {
    if (!form.project_id) {
        form.setError('project_id', 'Choose an existing project or add this name before saving.');

        return;
    }

    if (props.voucher) {
        form.patch(route('vouchers.update', props.voucher.id), { preserveScroll: true });

        return;
    }

    form.post(route('vouchers.store'), { preserveScroll: true });
};

const handleInvalidResponse = (event: Event) => {
    const response = (event as CustomEvent<{ response: { status: number } }>).detail.response;

    if (response.status === 409) {
        event.preventDefault();
        staleConflict.value = true;
    }
};

const removeInvalidListener = router.on('invalid', handleInvalidResponse);

const applyFreshVoucher = (voucher: VoucherRecord) => {
    const freshData: VoucherFormData = {
        record_version: voucher.record_version,
        reason: '',
        voucher_date: voucher.voucher_date,
        payee: voucher.payee,
        project_id: voucher.project_id,
        scope_of_work: voucher.scope_of_work ?? '',
        prepared_by: voucher.prepared_by,
        recommended_by: voucher.recommended_by ?? '',
        noted_by: voucher.noted_by ?? '',
        checked_by: voucher.checked_by ?? '',
        approved_by: voucher.approved_by ?? '',
        received_by: voucher.received_by ?? '',
        items: voucher.items.map((item) => ({ ...item, amount: item.amount ?? '' })),
        remarks: voucher.remarks.map((remark) => ({ ...remark })),
    };

    form.defaults(freshData);
    form.reset();
    form.clearErrors();
    projectInput.value = selectedProjectName(voucher);
    cancelForm.defaults({ record_version: voucher.record_version, reason: '' });
    cancelForm.reset();
};

const reloadCurrentVoucher = () => {
    if (!props.voucher) {
        return;
    }

    router.reload({
        only: ['voucher', 'projects', 'preparedBy', 'currentPdfUrl'],
        onSuccess: () => {
            if (props.voucher) {
                applyFreshVoucher(props.voucher);
            }

            staleConflict.value = false;
        },
    });
};

const refreshProjectOptions = () => {
    router.reload({
        only: ['projects'],
    });
};

const refreshAfterReconnect = () => {
    router.reload({
        only: props.voucher
            ? ['voucher', 'projects', 'preparedBy', 'currentPdfUrl']
            : ['projects', 'preparedBy'],
        onSuccess: () => {
            if (props.voucher && props.voucher.record_version > (form.record_version ?? 0)) {
                staleConflict.value = true;
            }
        },
    });
};

const { onVoucherChanged, onProjectChanged, onReconnect } = useRealtimeUpdates();
onVoucherChanged((event) => {
    if (
        props.voucher
        && event.voucher_id === props.voucher.id
        && event.record_version > (form.record_version ?? 0)
    ) {
        if (event.change_type === 'printed' && !form.isDirty && !form.processing) {
            router.reload({
                only: ['voucher', 'currentPdfUrl'],
                onSuccess: () => {
                    if (props.voucher) {
                        applyFreshVoucher(props.voucher);
                    }

                    staleConflict.value = false;
                },
            });

            return;
        }

        staleConflict.value = true;
    }
});
onProjectChanged(refreshProjectOptions);
onReconnect(refreshAfterReconnect);

const cancelVoucher = () => {
    if (!props.voucher || !window.confirm(`Cancel ${props.voucher.voucher_number}?`)) {
        return;
    }

    cancelForm.post(route('vouchers.cancel', props.voucher.id), { preserveScroll: true });
};

onBeforeUnmount(removeInvalidListener);
</script>

<template>
    <Head :title="isEditing ? `Edit ${voucher?.voucher_number}` : 'New voucher'" />

    <AuthenticatedLayout>
        <div class="mx-auto w-full max-w-screen-2xl">
            <PageHeader
                :title="isEditing ? 'Edit voucher' : 'New voucher'"
                description="Complete this screen in the same order and layout as the printed office voucher."
            >
                <template #before>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <Link :href="route('vouchers.index')" class="inline-flex min-h-10 items-center gap-2 font-semibold text-[#63716c] hover:text-[#16483d]">
                            <Icon name="arrow-left" :size="17" />
                            Vouchers
                        </Link>
                        <template v-if="isEditing && voucher">
                            <span class="text-[#c1cec5]" aria-hidden="true">/</span>
                            <span class="font-medium text-[#63716c]">{{ voucher.voucher_number }}</span>
                        </template>
                    </div>
                </template>
                <template #actions>
                    <span v-if="voucher" class="status-chip">{{ statusLabel(voucher.status) }}</span>
                    <form
                        v-if="canGeneratePdf && voucher"
                        :action="route('vouchers.print.store')"
                        method="post"
                        target="_blank"
                        class="screen-only"
                    >
                        <input type="hidden" name="_token" :value="csrfToken">
                        <input type="hidden" name="voucher_ids[]" :value="voucher.id">
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-[#202522] px-4 py-2 text-sm font-semibold text-white hover:bg-[#39423d] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e8b44e]">
                            <Icon name="file-text" :size="16" />
                            {{ voucher.status === 'printed' ? 'Print again' : 'Preview and print' }}
                        </button>
                    </form>
                    <a
                        v-if="currentPdfUrl"
                        :href="currentPdfUrl"
                        target="_blank"
                        rel="noopener"
                        class="screen-only inline-flex min-h-11 items-center justify-center rounded-lg border border-[#202522] px-4 py-2 text-sm font-semibold text-[#202522] hover:bg-white"
                    >
                        Open current PDF
                    </a>
                </template>
            </PageHeader>

            <div v-if="staleConflict" class="mt-6 flex flex-col gap-3 rounded-xl border border-[#d7b76b] bg-[#fff8e7] px-4 py-4 sm:flex-row sm:items-center sm:justify-between" role="alert" aria-live="assertive">
                <div>
                    <h2 class="font-semibold text-[#5b4314]">This voucher changed while you were editing.</h2>
                    <p class="mt-1 text-sm text-[#725d31]">Your unsaved changes are still on this screen. Reload the latest saved version before making another edit.</p>
                </div>
                <button
                    type="button"
                    class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg bg-[#16483d] px-4 text-sm font-semibold text-white hover:bg-[#0f382f] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e8b44e]"
                    :disabled="!voucher"
                    @click="reloadCurrentVoucher"
                >
                    Reload latest voucher
                </button>
            </div>

            <div v-if="page.props.flash.success" class="mt-6 rounded-xl border border-[#b8d5bf] bg-[#edf7ef] px-4 py-3 text-sm font-medium text-[#16483d]" role="status">
                {{ page.props.flash.success }}
            </div>

            <p class="screen-only mt-5 text-xs text-[#63716c] sm:hidden">Swipe sideways to view the full voucher layout.</p>

            <div class="voucher-canvas-scroll mt-5">
                <form class="voucher-form" @submit.prevent="submit">
                    <article class="voucher-paper" aria-labelledby="voucher-paper-title">
                        <header class="voucher-paper-heading">
                            <span v-if="voucher" class="voucher-paper-number">Voucher No. {{ voucher.voucher_number }}</span>
                            <h2 id="voucher-paper-title">VOUCHER FORM</h2>
                        </header>

                        <div class="voucher-paper-details">
                            <div class="voucher-paper-field voucher-paper-payee">
                                <label for="payee">Paid to</label>
                                <input id="payee" v-model="form.payee" type="text" maxlength="255" required :disabled="isCancelled" autocomplete="organization">
                                <InputError :message="form.errors.payee" />
                            </div>
                            <div class="voucher-paper-field voucher-paper-date">
                                <label id="voucher-date-label" for="voucher-date">Date</label>
                                <div class="voucher-date-value">
                                    <span aria-hidden="true">{{ voucherDateLabel }}</span>
                                    <input
                                        id="voucher-date"
                                        ref="voucherDateInput"
                                        v-model="form.voucher_date"
                                        type="date"
                                        required
                                        :disabled="isCancelled"
                                    >
                                    <button
                                        type="button"
                                        :disabled="isCancelled"
                                        aria-label="Choose voucher date"
                                        @click="openVoucherDatePicker"
                                    >
                                        <Icon name="calendar" :size="17" />
                                    </button>
                                </div>
                                <InputError :message="form.errors.voucher_date" />
                            </div>
                        </div>

                        <section class="voucher-project-field" aria-labelledby="project-heading">
                            <div class="voucher-project-row">
                                <label id="project-heading" for="project-name">Cost Center/Project (Scope of Work)</label>
                                <div class="voucher-project-line">
                                    <ComboBox
                                        id="project-name"
                                        label-id="project-heading"
                                        v-model="projectInput"
                                        :options="projectOptions"
                                        :create-option-label="projectAddOptionLabel"
                                        placeholder="Search or select a project"
                                        :disabled="isCancelled || projectForm.processing"
                                        described-by="project-name-error"
                                        :invalid="Boolean(form.errors.project_id)"
                                        @select="selectProject"
                                        @create="addProject"
                                    />
                                    <span class="voucher-separator" aria-hidden="true">-</span>
                                    <input
                                        id="scope-of-work"
                                        v-model="form.scope_of_work"
                                        type="text"
                                        maxlength="2000"
                                        placeholder="scope of work"
                                        :disabled="isCancelled"
                                        aria-label="Scope of work"
                                    >
                                </div>
                            </div>
                            <InputError id="project-name-error" :message="form.errors.project_id" />
                            <InputError class="screen-only" :message="projectForm.errors.name" />
                            <InputError :message="form.errors.scope_of_work" />
                        </section>

                        <section class="voucher-particulars" aria-labelledby="particulars-heading">
                            <table class="voucher-particulars-table">
                                <caption id="particulars-heading" class="sr-only">Voucher particulars and amounts</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">PARTICULARS</th>
                                        <th scope="col">Amount</th>
                                        <th class="voucher-edit-cell screen-only" scope="col"><span class="sr-only">Row actions</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(item, index) in form.items" :key="index">
                                        <td class="voucher-description-cell">
                                            <label class="sr-only" :for="'item-description-' + index">Particular {{ index + 1 }}</label>
                                            <textarea
                                                :id="'item-description-' + index"
                                                v-model="item.description"
                                                rows="1"
                                                maxlength="2000"
                                                required
                                                :disabled="isCancelled"
                                                :aria-invalid="Boolean(itemError(index, 'description'))"
                                            />
                                            <div class="voucher-item-controls screen-only">
                                                <label :for="'item-type-' + index">Line type</label>
                                                <select :id="'item-type-' + index" v-model="item.line_type" :disabled="isCancelled" @change="handleLineTypeChange(item)">
                                                    <option value="expense">Expense</option>
                                                    <option value="deduction">Deduction</option>
                                                    <option value="heading">Description only</option>
                                                </select>
                                                <InputError :message="itemError(index, 'description')" />
                                                <InputError :message="itemError(index, 'line_type')" />
                                            </div>
                                        </td>
                                        <td class="voucher-amount-cell">
                                            <template v-if="item.line_type !== 'heading'">
                                                <label class="sr-only" :for="'item-amount-' + index">Amount for particular {{ index + 1 }}</label>
                                                <input
                                                    :id="'item-amount-' + index"
                                                    v-model="item.amount"
                                                    type="text"
                                                    inputmode="decimal"
                                                    pattern="[0-9]+(\.[0-9]{1,2})?"
                                                    required
                                                    :disabled="isCancelled"
                                                    :aria-invalid="Boolean(itemError(index, 'amount'))"
                                                >
                                                <InputError :message="itemError(index, 'amount')" />
                                            </template>
                                        </td>
                                        <td class="voucher-edit-cell screen-only">
                                            <button
                                                v-if="!isCancelled"
                                                type="button"
                                                :disabled="form.items.length === 1"
                                                :aria-label="'Remove particular ' + (index + 1)"
                                                @click="removeItem(index)"
                                            >
                                                Remove
                                            </button>
                                        </td>
                                    </tr>
                                    <tr v-for="(remark, index) in form.remarks" :key="remark.id ?? `new-${index}`" class="voucher-remark-row">
                                        <td class="voucher-description-cell">
                                            <label class="sr-only" :for="'remark-text-' + index">Remark {{ index + 1 }}</label>
                                            <textarea
                                                :id="'remark-text-' + index"
                                                v-model="remark.text"
                                                :class="'voucher-remark-text--' + remark.color"
                                                rows="1"
                                                maxlength="2000"
                                                required
                                                :disabled="isCancelled"
                                                :aria-invalid="Boolean(remarkError(index, 'text'))"
                                            />
                                            <div class="voucher-item-controls screen-only">
                                                <label :for="'remark-color-' + index">Remark color</label>
                                                <select :id="'remark-color-' + index" v-model="remark.color" :disabled="isCancelled">
                                                    <option value="black">Black</option>
                                                    <option value="red">Red</option>
                                                </select>
                                                <InputError :message="remarkError(index, 'text')" />
                                                <InputError :message="remarkError(index, 'color')" />
                                            </div>
                                        </td>
                                        <td class="voucher-amount-cell" />
                                        <td class="voucher-edit-cell screen-only">
                                            <button
                                                v-if="!isCancelled"
                                                type="button"
                                                :aria-label="'Remove remark ' + (index + 1)"
                                                @click="removeRemark(index)"
                                            >
                                                Remove
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th scope="row">TOTAL ₱</th>
                                        <td class="voucher-amount-cell"><span>{{ totalPreview }}</span></td>
                                        <td class="voucher-edit-cell screen-only"></td>
                                    </tr>
                                </tfoot>
                            </table>

                            <div class="voucher-particulars-actions screen-only">
                                <button v-if="!isCancelled" type="button" @click="addItem">+ Add particular</button>
                                <button v-if="!isCancelled" type="button" @click="addRemark">+ Add remark</button>
                                <p>Amounts are entered as positive values. Deductions reduce the total.</p>
                                <InputError :message="form.errors.items" />
                            </div>
                            <p class="voucher-total-note screen-only">Preview only. The saved total is recalculated by the server.</p>
                        </section>

                        <div class="voucher-receipt">
                            RECEIVED FROM <strong>{{ printSettings.company_name }}</strong> the amount of PESOS Php
                            <span class="voucher-amount-line" aria-hidden="true"></span>
                            <span class="voucher-payment-static">full/partial</span>
                            of amount described above.
                        </div>

                        <section class="voucher-signatures" aria-label="Paper signature roles">
                            <div class="voucher-signature voucher-signature--prepared">
                                <label for="prepared-by">Prepared by</label>
                                <input id="prepared-by" v-model="form.prepared_by" type="text" maxlength="255" required :disabled="isCancelled">
                                <InputError :message="form.errors.prepared_by" />
                                <span>PREPARED BY:</span>
                            </div>
                            <div class="voucher-signature">
                                <label id="recommended-by-label" class="sr-only" for="recommended-by">Recommended by</label>
                                <ComboBox id="recommended-by" label-id="recommended-by-label" v-model="form.recommended_by" :options="employeeOptions" placeholder="Select or type a name" :disabled="isCancelled" described-by="recommended-by-error" :invalid="Boolean(form.errors.recommended_by)" />
                                <InputError id="recommended-by-error" :message="form.errors.recommended_by" />
                                <span>RECOMMENDED BY:</span>
                            </div>
                            <div class="voucher-signature">
                                <label id="noted-by-label" class="sr-only" for="noted-by">Noted by</label>
                                <ComboBox id="noted-by" label-id="noted-by-label" v-model="form.noted_by" :options="employeeOptions" placeholder="Select or type a name" :disabled="isCancelled" described-by="noted-by-error" :invalid="Boolean(form.errors.noted_by)" />
                                <InputError id="noted-by-error" :message="form.errors.noted_by" />
                                <span>NOTED BY:</span>
                            </div>
                            <div class="voucher-signature">
                                <label id="checked-by-label" class="sr-only" for="checked-by">Checked by</label>
                                <ComboBox id="checked-by" label-id="checked-by-label" v-model="form.checked_by" :options="employeeOptions" placeholder="Select or type a name" :disabled="isCancelled" described-by="checked-by-error" :invalid="Boolean(form.errors.checked_by)" />
                                <InputError id="checked-by-error" :message="form.errors.checked_by" />
                                <span>CHECKED BY:</span>
                            </div>
                            <div class="voucher-signature">
                                <label id="approved-by-label" class="sr-only" for="approved-by">Approved by</label>
                                <ComboBox id="approved-by" label-id="approved-by-label" v-model="form.approved_by" :options="employeeOptions" placeholder="Select or type a name" :disabled="isCancelled" described-by="approved-by-error" :invalid="Boolean(form.errors.approved_by)" />
                                <InputError id="approved-by-error" :message="form.errors.approved_by" />
                                <span>APPROVED BY:</span>
                            </div>
                            <div class="voucher-signature">
                                <label id="received-by-label" class="sr-only" for="received-by">Received by</label>
                                <ComboBox id="received-by" label-id="received-by-label" v-model="form.received_by" :options="employeeOptions" placeholder="Select or type a name" :disabled="isCancelled" described-by="received-by-error" :invalid="Boolean(form.errors.received_by)" />
                                <InputError id="received-by-error" :message="form.errors.received_by" />
                                <span>RECEIVED BY:</span>
                            </div>
                        </section>

                        <footer class="voucher-paper-footer">
                            <div><span>Form No.:</span> <strong>{{ printSettings.form_number }}</strong></div>
                            <div><span>Effective Date:</span> <strong>{{ effectiveDateLabel }}</strong></div>
                            <div><span>Revision No.:</span> <strong>{{ printSettings.template_revision }}</strong></div>
                            <p>{{ printSettings.procedural_notices }}</p>
                        </footer>
                    </article>

                    <section v-if="voucher" class="voucher-record-note screen-only" aria-label="Record metadata">
                        <span>Created by {{ voucher.created_by }}</span>
                        <span>Record version {{ voucher.record_version }}</span>
                    </section>

                    <section v-if="needsEditReason && !isCancelled" class="voucher-edit-reason screen-only" aria-labelledby="edit-reason-heading">
                        <h2 id="edit-reason-heading">Reason for this post-print edit</h2>
                        <p>A new revision will be created for fresh paper signatures.</p>
                        <label for="edit-reason">Reason</label>
                        <textarea id="edit-reason" v-model="form.reason" rows="3" maxlength="2000" required />
                        <InputError :message="form.errors.reason" />
                    </section>

                    <div v-if="!isCancelled" class="voucher-form-actions screen-only">
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="submit" :disabled="form.processing">
                                {{ form.processing ? 'Saving…' : isEditing ? 'Save changes' : 'Save voucher' }}
                            </button>
                            <Link :href="route('vouchers.index')">Cancel editing</Link>
                            <InputError :message="form.errors.record_version" />
                        </div>
                        <Link v-if="voucher" :href="route('vouchers.history', voucher.id)">View activity history</Link>
                    </div>
                </form>
            </div>

            <section v-if="canCancel" class="voucher-cancellation screen-only" aria-labelledby="cancel-voucher-heading">
                <div>
                    <h2 id="cancel-voucher-heading">Cancel this voucher</h2>
                    <p>The voucher and its number remain in history. Cancellation cannot be undone.</p>
                    <form class="mt-5" @submit.prevent="cancelVoucher">
                        <label for="cancellation-reason">Reason for cancellation</label>
                        <textarea id="cancellation-reason" v-model="cancelForm.reason" rows="3" maxlength="2000" required />
                        <InputError :message="cancelForm.errors.reason" />
                        <button type="submit" :disabled="cancelForm.processing">
                            {{ cancelForm.processing ? 'Cancelling…' : 'Cancel voucher' }}
                        </button>
                    </form>
                </div>
            </section>

            <div v-if="isCancelled" class="voucher-cancelled-note screen-only" role="status">
                This voucher is cancelled and can no longer be edited.
                <Link v-if="voucher" :href="route('vouchers.history', voucher.id)">View history</Link>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
