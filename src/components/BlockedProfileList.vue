<template>
    <div>
        <k-headline tag="h2">Blocked profiles</k-headline>

        <k-table
            :columns="{
                host: { label: 'Profile' },
                blockDate: { label: 'Blocked', align: 'right' },
            }"
            :index="false"
            :rows="profileList"
            :pagination="{
                page: pagination.page,
                limit: pagination.limit,
                total: profiles.length,
                details: true,
            }"
            @paginate="pagination.page = $event.page"
            empty="No blocked profiles"
        >
            <template #options="{ row }">
                <k-options-dropdown :options="dropdownOptions(row)" />
            </template>
        </k-table>
    </div>
</template>

<script>
export default {
    props: {
        profiles: Array,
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
        dropdownOptions(row) {
            const entries = [
                {
                    label: 'Unblock profile',
                    icon: 'trash',
                    theme: 'green',
                    click: () =>
                        panel.dialog.open(`icUnblockProfile`, {
                            query: {
                                profileUrl: row.profileUrl,
                            },
                        }),
                },
            ]

            return entries
        },
    },
    computed: {
        index() {
            return (this.pagination.page - 1) * this.pagination.limit + 1
        },
        profileList() {
            return this.profileEntries.slice(this.index - 1, this.pagination.limit * this.pagination.page)
        },
        profileEntries() {
            return this.profiles.map(profile => {
                return {
                    profileUrl: profile.url,
                    blockDate: this.$library.dayjs(profile.created_at).format('D.M.YYYY H:m'),
                }
            })
        },
    },
}
</script>
