<template>
    <div class="ic-service-list">
        <label v-for="item in this.openItems" :key="item.value" class="service-item">
            <k-icon v-if="item.icon" :type="item.icon" />
            <span class="service-item__text">{{ item.text }}</span>
            <input
                type="checkbox"
                :checked="item.checked"
                :disabled="item.disabled"
                @change="toggle(item.value, $event.target.checked)"
            />
        </label>
        <div
            v-for="item in this.sentItems"
            :key="item.value"
            class="service-item"
            @click="() => this.showPostDetails(item.id)"
        >
            <k-icon v-if="item.icon" :type="item.icon" />
            <span class="service-item__text">{{ item.text }}</span>
            <k-tag
                v-for="(stat, key) in item.stats"
                :icon="mentionTypeIcon(key)"
                :theme="stat > 0 ? 'positive' : 'disabled'"
                :text="`${stat}`"
                :key="key"
            />
            <k-icon type="open" />
        </div>
    </div>
</template>

<script>
export default {
    emits: ['input'],
    props: {
        items: { type: Array, default: () => [] },
        value: { type: Array, default: () => [] },
    },
    computed: {
        openItems() {
            return this.items.filter(item => item.status !== 'SENT')
        },
        sentItems() {
            return this.items.filter(item => item.status === 'SENT')
        },
    },
    methods: {
        toggle(itemValue, checked) {
            const nextValue = checked
                ? [...new Set([...this.value, itemValue])]
                : this.value.filter(value => value !== itemValue)

            this.$emit('input', nextValue)
        },
        showPostDetails(service) {
            const post = this.items.find(post => post.id === service)

            panel.drawer.open({
                component: 'post-drawer',
                props: {
                    icon: post.postService,
                    title: 'Responses',
                    post: {
                        id: post.postId,
                        postContent: post.postContent,
                        externalId: post.externalId,
                    },
                },
            })
        },
        mentionTypeIcon(mentionType) {
            switch (mentionType) {
                case 'like-of':
                    return 'heart'
                case 'repost-of':
                    return 'share'
                case 'mention-of':
                    return 'quote'
                case 'in-reply-to':
                    return 'chat'
                default:
                    return 'blank'
            }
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

    .post-stats {
        display: flex;
        flex-direction: row;
        gap: var(--spacing-4);

        li {
            display: inline-flex;
            flex-direction: row;
            gap: var(--spacing-1);
        }
    }

    .link {
        display: flex;
        align-items: center;
        gap: var(--spacing-1);
    }

    .service-item:has(input:checked) {
        background-color: light-dark(var(--color-blue-250), var(--color-blue-800));
    }

    .service-item__text {
        flex: 1;
    }
}
</style>
