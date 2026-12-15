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
            // processRunning: false,
            // due: this.responses.urls.due ?? 0,
            // processed: 0,
            // newResponses: 0,
            // button: {
            //     label: 'Check due URLs for responses',
            //     icon: 'checklist',
            // },
            // iteration: 0,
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
    //     methods: {
    //         printNumberValue(value) {
    //             const className = value === 0 ? 'muted' : ''
    //             return `<span class="${className}">${value}</span>`
    //         },
    //
    //         processQueue() {
    //             this.processRunning = true
    //             this.button.label = `Fetching URLs...`
    //             this.button.icon = 'loader'
    //
    //             this.iteration++
    //             panel.api
    //                 .post(`indieconnector/responses/fill-queue`, {})
    //                 .then(response => {
    //                     this.newResponses += response.responses
    //                     this.processed += response.urls
    //                     this.due -= response.urls
    //                 })
    //                 .then(() => {
    //                     if (this.due > 0 && this.processed > 0) {
    //                         this.processQueue()
    //                         return Promise.resolve()
    //                     }
    //
    //                     this.button.label = `Done`
    //                     this.button.icon = 'check'
    //
    //                     if (this.newResponses > 0) {
    //                         this.processRunning = false
    //                         this.processResponses()
    //                     } else {
    //                         this.iteration = 0
    //                         this.processRunning = false
    //                         this.button.label = `Check due URLs for responses`
    //                         this.button.icon = 'checklist'
    //                     }
    //                 })
    //         },
    //
    //         processResponses() {
    //             this.processRunning = true
    //             this.button.label = `Processing ${this.newResponses} responses...`
    //             this.button.icon = 'loader'
    //
    //             panel.api
    //                 .post(`indieconnector/responses/process-queue`, {})
    //                 .then(response => {
    //                     this.newResponses -= response.processed
    //                 })
    //                 .then(() => {
    //                     if (this.newResponses > 0 && this.processed > 0) {
    //                         this.processResponses()
    //                         return Promise.resolve()
    //                     }
    //
    //                     this.button.label = `Check due URLs for responses`
    //                     this.button.icon = 'checklist'
    //                     this.processRunning = false
    //                     panel.reload()
    //                 })
    //         },
    //     },
    computed: {
        postList() {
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
