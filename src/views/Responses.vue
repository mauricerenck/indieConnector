<template>
    <k-panel-inside>
        <TabNavigation activeTab="responses" :queuesDisabled="false" :itemsInQueue="2000" />

        <div class="k-indieconnector-view">
            <k-stats :reports="this.reports" />
            <PostList :posts="posts" />
        </div>
    </k-panel-inside>
</template>

<script>
export default {
    props: {
        disabled: Boolean,
        queuedItems: Object,
        itemsInQueue: Number,
        responses: Object,
        posts: Object,
    },

    computed: {
        reports() {
            return this.responses.stats.map(stat => {
                if (stat.id === 'date') {
                    const relativeDate = this.relativeDate(stat.value)
                    return {
                        value: relativeDate,
                        label: stat.label,
                        info: stat.info,
                        icon: 'clock',
                        dialog: 'icFetchResponses',
                    }
                }

                return stat
            })
        },
    },
    methods: {
        relativeDate(timestamp) {
            if (Number.isNaN(timestamp)) return ''

            const now = new Date().getTime() / 1000
            const seconds = timestamp - now
            const units = [
                ['year', 60 * 60 * 24 * 365],
                ['month', 60 * 60 * 24 * 30],
                ['week', 60 * 60 * 24 * 7],
                ['day', 60 * 60 * 24],
                ['hour', 60 * 60],
                ['minute', 60],
                ['second', 1],
            ]

            const [unit, size] = units.find(([, size]) => Math.abs(seconds) >= size) ?? ['second', 1]

            return new Intl.RelativeTimeFormat('en', { numeric: 'auto' }).format(Math.round(seconds / size), unit)
        },
    },
}
</script>

<style lang="css">
.k-webmentions-queue-view {
    .wrapper {
        background: #fff;
        box-shadow: var(--box-shadow-item);
        padding: 10px 20px;
        margin-top: var(--spacing-6);
    }

    .muted {
        color: light-dark(var(--color-gray-600), var(--color-gray-300));
    }

    h2 {
        font-size: var(--text-3xl);
        margin: 2em 0 1em 0;
    }

    .bottom-margin {
        margin-bottom: var(--spacing-6);
    }

    .status {
        border: 1px solid var(--color-gray-400);
        background-color: light-dark(var(--color-gray-200), var(--color-gray-700));

        border-radius: var(--rounded-md);
        padding: var(--spacing-1) var(--spacing-2);

        &.error {
            border: 1px solid var(--color-red-400);
            background-color: light-dark(var(--color-red-600), var(--color-red-300));
        }

        &.running {
            border: 1px solid var(--color-blue-400);
            background-color: light-dark(var(--color-blue-600), var(--color-blue-300));
        }

        &.failed {
            border: 1px solid var(--color-red-600);
            background-color: light-dark(var(--color-red-600), var(--color-red-300));
        }

        &.success {
            border: 1px solid var(--color-green-400);
            background-color: light-dark(var(--color-green-600), var(--color-green-300));
        }
    }
}
</style>
