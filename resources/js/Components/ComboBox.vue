<script setup lang="ts">
import { computed, ref } from 'vue';

export interface ComboBoxOption {
    label: string;
    value: string;
}

const props = withDefaults(defineProps<{
    id: string;
    labelId: string;
    modelValue: string;
    options: ComboBoxOption[];
    disabled?: boolean;
    placeholder?: string;
    createOptionLabel?: string;
    describedBy?: string;
    invalid?: boolean;
}>(), {
    disabled: false,
    placeholder: '',
    createOptionLabel: '',
    describedBy: undefined,
    invalid: false,
});

const emit = defineEmits<{
    'update:modelValue': [value: string];
    select: [option: ComboBoxOption];
    create: [value: string];
}>();

const isOpen = ref(false);
const activeIndex = ref(-1);
const listboxId = computed(() => `${props.id}-listbox`);
const filteredOptions = computed(() => {
    const query = props.modelValue.trim().toLocaleLowerCase();

    return props.options.filter((option) => option.label.toLocaleLowerCase().includes(query));
});
const hasCreateOption = computed(() => props.createOptionLabel.trim() !== '');
const optionCount = computed(() => filteredOptions.value.length + (hasCreateOption.value ? 1 : 0));
const isExpanded = computed(() => isOpen.value && optionCount.value > 0);
const activeDescendant = computed(() =>
    isExpanded.value && activeIndex.value >= 0 && activeIndex.value < optionCount.value
        ? `${props.id}-option-${activeIndex.value}`
        : undefined);

const optionId = (index: number) => `${props.id}-option-${index}`;

const selectOption = (index: number) => {
    if (index < filteredOptions.value.length) {
        const option = filteredOptions.value[index];

        if (option) {
            emit('update:modelValue', option.label);
            emit('select', option);
        }
    } else if (hasCreateOption.value) {
        emit('update:modelValue', props.modelValue.trim());
        emit('create', props.modelValue.trim());
    }

    isOpen.value = false;
    activeIndex.value = -1;
};

const handleInput = (event: Event) => {
    emit('update:modelValue', (event.target as HTMLInputElement).value);
    isOpen.value = true;
    activeIndex.value = -1;
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        if (optionCount.value === 0) {
            return;
        }

        event.preventDefault();
        isOpen.value = true;

        if (activeIndex.value < 0) {
            activeIndex.value = event.key === 'ArrowDown' ? 0 : optionCount.value - 1;
        } else {
            const direction = event.key === 'ArrowDown' ? 1 : -1;
            activeIndex.value = (activeIndex.value + direction + optionCount.value) % optionCount.value;
        }

        document.getElementById(optionId(activeIndex.value))?.scrollIntoView({ block: 'nearest' });

        return;
    }

    if (event.key === 'Enter' && isExpanded.value) {
        event.preventDefault();
        selectOption(activeIndex.value < 0 ? 0 : activeIndex.value);

        return;
    }

    if (event.key === 'Escape' && isOpen.value) {
        event.preventDefault();
        isOpen.value = false;
        activeIndex.value = -1;
    }
};

const openOptions = () => {
    isOpen.value = true;
};

const closeOptions = () => {
    isOpen.value = false;
    activeIndex.value = -1;
};
</script>

<template>
    <div class="voucher-combobox">
        <input
            :id="id"
            :value="modelValue"
            :placeholder="placeholder"
            :disabled="disabled"
            :aria-labelledby="labelId"
            :aria-controls="listboxId"
            :aria-expanded="isExpanded"
            :aria-activedescendant="activeDescendant"
            :aria-describedby="describedBy"
            :aria-invalid="invalid || undefined"
            aria-autocomplete="list"
            autocomplete="off"
            role="combobox"
            class="voucher-combobox-input"
            @input="handleInput"
            @focus="openOptions"
            @blur="closeOptions"
            @keydown="handleKeydown"
        >

        <ul v-if="isExpanded" :id="listboxId" class="voucher-combobox-listbox screen-only" role="listbox">
            <li
                v-for="(option, index) in filteredOptions"
                :id="optionId(index)"
                :key="`${option.value}-${index}`"
                class="voucher-combobox-option"
                :class="{ 'is-active': activeIndex === index }"
                role="option"
                :aria-selected="activeIndex === index"
                @pointerdown.prevent
                @mouseenter="activeIndex = index"
                @click="selectOption(index)"
            >
                {{ option.label }}
            </li>
            <li
                v-if="hasCreateOption"
                :id="optionId(filteredOptions.length)"
                class="voucher-combobox-option voucher-combobox-create-option"
                :class="{ 'is-active': activeIndex === filteredOptions.length }"
                role="option"
                :aria-selected="activeIndex === filteredOptions.length"
                @pointerdown.prevent
                @mouseenter="activeIndex = filteredOptions.length"
                @click="selectOption(filteredOptions.length)"
            >
                {{ createOptionLabel }}
            </li>
        </ul>
    </div>
</template>
