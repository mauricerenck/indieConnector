<template>
    <k-panel-inside>
        <TabNavigation activeTab="webmentions" :queuesDisabled="false" :itemsInQueue="2000" />

        <div class="k-indieconnector-view">
            <k-stats :reports="this.reports" />

            <div class="date-selection">
                <k-date-field
                    :value="selectedDate"
                    :time="false"
                    :step="{ size: 1, unit: 'month' }"
                    display="MM / YYYY"
                    name="date"
                    label="View data for month"
                    @input="goToMonth"
                />
            </div>

            <WebmentionSummary :summary="summary" />
            <Sources :sources="sources" />
            <Targets :targets="targets" />
        </div>
    </k-panel-inside>
</template>

<script>
export default {
    props: {
        year: String,
        month: String,
        stats: Array,

        summary: Object,
        targets: Object,
        sources: Object,
        authors: Array,
        sent: Array,
        itemsInQueue: Number,
        queuesDisabled: Boolean,
    },
    data() {
        return {
            pagination: {
                page: 1,
                limit: 10,
                total: 0,
            },
            processIndex: 0,
            processRunning: false,
        }
    },
    computed: {
        selectedDate() {
            return `${this.year}-${this.month}-01`
        },
        reports() {
            return this.stats.map(stat => {
                if (stat.id === 'queued') {
                    return {
                        value: `${stat.value}`,
                        label: stat.label,
                        info: stat.info,
                        icon: 'clock',
                        dialog: 'icProcessWebmentions',
                    }
                }

                return {
                    value: `${stat.value}`,
                    label: stat.label,
                    info: stat.info,
                }
            })
        },
    },
    methods: {
        goToMonth(date) {
            const panelPath = window.location.pathname.split('indieconnector')
            const newDate = this.$library.dayjs(date)
            window.location.pathname = `${panelPath[0]}indieconnector/${newDate.format('YYYY/MM')}`
        },
    },
}
</script>

<style lang="css">
.k-indieconnector-view {
    .date-selection {
        margin: var(--spacing-12) 0;
    }

    .wrapper {
        background: #fff;
        box-shadow: var(--box-shadow-item);
        padding: 10px 20px;
        margin-top: var(--spacing-6);
    }

    .muted {
        color: light-dark(var(--color-gray-600), var(--color-gray-700));
    }

    .shortened-text {
        display: block;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 80ch;
    }

    h2 {
        font-size: var(--text-3xl);
        margin: 2em 0 1em 0;
    }

    .center-icon {
        display: flex;
        justify-content: center;

        svg {
            display: inline-block;
        }
    }

    .group-label {
        background-color: light-dark(var(--color-blue-700), var(--color-blue-800));
        color: var(--color-white);
        padding: 2px 5px;
        border-radius: var(--rounded-md);
    }
}
</style>
