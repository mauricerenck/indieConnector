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
    },

    computed: {
        tabList() {
            const tabs = [{ name: 'webmentions', label: 'Webmentions', link: '/indieconnector' }]
            tabs.push({ name: 'responses', label: 'Responses', link: '/indieconnector/responses' })
            tabs.push({ name: 'manage', label: 'Management', link: '/indieconnector/manage' })
            tabs.push({ name: 'status', label: 'Settings', link: '/indieconnector/config' })

            return tabs
        },
    },
}
</script>
