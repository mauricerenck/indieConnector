<template>
    <div>
        <k-headline tag="h2">Blocked webmention hosts</k-headline>

        <k-table
            :columns="{
                host: { label: 'Host' },
                direction: { label: 'Direction', type: 'html', width: '100px', align: 'center' },
                blockDate: { label: 'Blocked', align: 'right' },
            }"
            :index="false"
            :rows="hostList"
            :pagination="{
                page: pagination.page,
                limit: pagination.limit,
                total: hosts.length,
                details: true,
            }"
            @paginate="pagination.page = $event.page"
            empty="No blocked hosts"
        >
            <template #options="{ row }">
                <k-options-dropdown :options="dropdownOptions(row)" />
            </template>
        </k-table>
    </div>
</template>

<script>
import { renderIcon, printNumberValue } from '../helpers.js'

export default {
    props: {
        hosts: Array,
    },
    data() {
        return {
            pagination: {
                page: 1,
                limit: 10,
            },
        }
    },
    methods: {
        printNumberValue,
        renderIcon,
        dropdownOptions(row) {
            const entries = [
                {
                    label: 'Unblock Host',
                    icon: 'trash',
                    theme: 'green',
                    click: () => this.unblockEntry(row, true),
                },
                {
                    label: 'Unblock URL',
                    icon: 'trash',
                    theme: 'green',
                    click: () => this.unblockEntry(row, false),
                },
            ]

            return entries
        },
        unblockEntry(row, hostOnly) {
            panel.api
                .post(`indieconnector/unblock/url`, {
                    id: row.host,
                    url: row.host,
                    direction: 'incoming',
                    hostOnly: hostOnly,
                })
                .then(_response => {
                    panel.reload()
                })
        },
    },
    computed: {
        index() {
            return (this.pagination.page - 1) * this.pagination.limit + 1
        },
        hostList() {
            return this.hostEntries.slice(this.index - 1, this.pagination.limit * this.pagination.page)
        },
        hostEntries() {
            return this.hosts.map(host => {
                return {
                    host: host.url,
                    blockDate: this.$library.dayjs(host.created_at).format('D.M.YYYY H:m'),
                    direction:
                        host.direction == 'incoming'
                            ? this.renderIcon('down', 'status-icon')
                            : this.renderIcon('up', 'status-icon'),
                }
            })
        },
    },
}
</script>
<style lang="css">
.k-indieconnector-view {
    .status-icon {
        width: 20px;
        height: 20px;
        color: light-dark(var(--color-gray-700), var(--color-gray-250));
    }
}
</style>
