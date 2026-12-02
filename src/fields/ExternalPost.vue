<template>
    <div class="ic-service-list">
        <label v-for="item in items" :key="item.value" class="service-item">
            <k-icon v-if="item.icon" :type="item.icon" />
            <span class="service-item__text">{{ item.text }}</span>
            <input
                type="checkbox"
                :checked="true"
                :disabled="item.disabled"
                @change="toggle(item.value, $event.target.checked)"
            />
        </label>
    </div>
</template>

<script>
export default {
    emits: ['input'],
    props: {
        items: { type: Array, default: () => [] },
        value: { type: Array, default: () => [] },
    },
    methods: {
        toggle(itemValue, checked) {
            const nextValue = checked
                ? [...new Set([...this.value, itemValue])]
                : this.value.filter(value => value !== itemValue)

            this.$emit('input', nextValue)
        },
    },
}
</script>

<style>
.ic-service-list {
    display: grid;
    gap: var(--spacing-1);

    .service-item {
        display: flex;
        align-items: center;
        gap: var(--spacing-1);
        padding: var(--spacing-3);
        box-shadow: var(--shadow-md);
        border-radius: var(--rounded-md);
        cursor: pointer;
        background-color: var(--item-color-back);
    }

    .service-item:has(input:checked) {
        background-color: light-dark(var(--color-blue-250), var(--color-blue-800));
    }

    .service-item__text {
        flex: 1;
    }
}
</style>
