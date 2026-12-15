<template>
    <div class="k-webmentions-view">
        <k-header>IndieConnector</k-header>
        <k-tabs :tab="activeTab" :tabs="tabList" theme="warning" />
    </div>
</template>
<script>
export default {
    props: {
        activeTab: String,
        queuesDisabled: Boolean,
        itemsInQueue: Number,
    },

    computed: {
        tabList() {
            const tabs = [{ name: 'webmentions', label: 'Webmentions', link: '/indieconnector' }]
            tabs.push({ name: 'responses', label: 'Responses', link: '/indieconnector/responses' })
            tabs.push({ name: 'status', label: 'Status', link: '/indieconnector/config' })

            return tabs
        },
    },
}
</script>
