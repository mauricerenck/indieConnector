<template>
    <div>
        <k-headline tag="h2">Responses</k-headline>

        <k-table
            :columns="{
                postServiceIcon: { label: 'Service', type: 'html', width: '60px', align: 'center' },
                pageTitle: { label: 'Page' },
                postContent: { label: 'Post' },
                postDate: { label: 'Sent', align: 'right' },
                responses: { label: 'Responses', type: 'number', width: '100px', align: 'right' },
                active: { label: 'Collecting', type: 'html', width: '60px', align: 'center' },
            }"
            :index="false"
            :rows="postList"
            :pagination="{
                page: pagination.page,
                limit: pagination.limit,
                total: postEntries.length,
                details: true,
            }"
            @paginate="pagination.page = $event.page"
            empty="No URLs registered. Go post something!"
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
        posts: Array,
        limit: Number,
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
                    label: 'Show responses',
                    icon: 'chat',
                    click: () => this.showPostDetails(row.id),
                },
                {
                    label: 'Manage responses',
                    icon: 'dashboard',
                    click: () => this.showPostManger(row.id),
                },
                '-',
                {
                    label: `Show on ${row.postService}`,
                    icon: 'open',
                    link: row.postUrl,
                    target: '_blank',
                },
                {
                    label: 'Open Page',
                    icon: 'open',
                    click: () => window.open(row.pagePageUrl, '_blank'),
                },
                {
                    label: 'Open in panel',
                    icon: 'kirby',
                    link: row.pagePanelUrl,
                },
            ]

            return entries
        },
        showPostDetails(id) {
            const post = this.posts.find(post => post.id === id)

            panel.drawer.open({
                component: 'post-drawer',
                props: {
                    icon: post.postService,
                    title: 'Responses',
                    post: post,
                },
            })
        },
        showPostManger(id) {
            const post = this.posts.find(post => post.id === id)

            panel.drawer.open({
                component: 'post-management-drawer',
                props: {
                    icon: post.postService,
                    title: 'Post Manager',
                    post: post,
                },
            })
        },
    },
    computed: {
        index() {
            return (this.pagination.page - 1) * this.pagination.limit + 1
        },
        postList() {
            return this.postEntries.slice(this.index - 1, this.pagination.limit * this.pagination.page)
        },
        postEntries() {
            return this.posts.map(post => {
                return {
                    id: post.id,
                    postServiceIcon: this.renderIcon(post.postService, 'service-icon'),
                    postService: post.postService,
                    postContent: this.$helper.string.stripHTML(post.postContent),
                    postDate: this.$library.dayjs(post.sentDate).format('D.M.YYYY H:m'),
                    postUrl: post.postUrl,
                    pageTitle: post.pageTitle,
                    pagePanelUrl: post.pagePanelUrl,
                    pagePageUrl: post.pagePageUrl,
                    responses: post.responses,
                    active:
                        post.active == 1
                            ? this.renderIcon('success', 'status-icon')
                            : this.renderIcon('blocked', 'status-icon'),
                }
            })
        },
    },
}
</script>
<style lang="css">
.k-indieconnector-view {
    .service-icon {
        width: 25px;
        height: 25px;
        color: light-dark(var(--color-gray-700), var(--color-gray-250));
    }
    .status-icon {
        width: 20px;
        height: 20px;
        color: light-dark(var(--color-gray-700), var(--color-gray-250));
    }
}
</style>
