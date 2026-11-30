<template>
    <k-items :items="items" layout="list" :link="false" :selecting="true" :selected="selected" />
    {{ JSON.stringify(items) }}
</template>

<script>
export default {
    props: {
        items: { type: Array, default: () => [] },
        value: { type: Array, default: () => [] },
    },
    methods: {
        toggle(item) {
            if (item.selectable === false) return

            const value = this.value.includes(item.value)
                ? this.value.filter(v => v !== item.value)
                : [...this.value, item.value]

            // this.$emit('input', value)
        },
    },
}
</script>
